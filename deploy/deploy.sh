#!/usr/bin/env bash
# Wdrożenie bieżącej gałęzi na serwerze: aktualizacja kodu z GitHuba, kontenery, zależności, migracje.
# Uruchamiany w katalogu aplikacji na serwerze (bezpośrednio lub przez deploy/remote.sh z WSL).
#
# Użycie: deploy/deploy.sh [--dry-run] [--force] [--bez-wersji]
#   --dry-run     tylko pokazuje nowe commity i planowane działania, niczego nie zmienia
#   --force       wykonuje kroki wdrożenia także wtedy, gdy nie ma nowych commitów
#   --bez-wersji  świadome wdrożenie zmian kodu bez podbicia builder.version
set -euo pipefail

info() { printf '\n==> %s\n' "$*"; }
fail() { printf '\nBŁĄD: %s\n' "$*" >&2; exit 1; }

env_value() {
    grep -E "^$1=" .env | tail -n 1 | cut -d= -f2- | sed -E 's/^["'\'']|["'\'']$//g'
}

# Przerwane wdrożenie nie może zostawić wyłączonego schedulera
restore_scheduler() {
    if [ "${SCHEDULER_STOPPED:-0}" = 1 ]; then
        echo "Przywracanie schedulera po przerwanym wdrożeniu" >&2
        docker compose up -d scheduler >&2 || true
    fi
}

# Zmiana nazw gałęzi: stara wersja main → old-gg, develop → old-gg-develop; nowa new-gg → main,
# new-gg-develop → develop. Lokalna gałąź dostaje nową nazwę tylko wtedy, gdy jej gałąź zdalna znikła albo nie jest
# już kontynuacją lokalnej, a gałąź zdalna o nowej nazwie zawiera bieżący stan. Pliki zostają bez zmian.
rename_branch() {
    local branch target
    branch=$(git branch --show-current)
    case "$branch" in
        main) target=old-gg ;;
        develop) target=old-gg-develop ;;
        new-gg) target=main ;;
        new-gg-develop) target=develop ;;
        *) return 0 ;;
    esac
    if git rev-parse -q --verify "refs/remotes/origin/$branch" > /dev/null \
        && git merge-base --is-ancestor HEAD "refs/remotes/origin/$branch"; then
        return 0
    fi
    git rev-parse -q --verify "refs/remotes/origin/$target" > /dev/null || return 0
    git merge-base --is-ancestor HEAD "refs/remotes/origin/$target" || return 0
    if git rev-parse -q --verify "refs/heads/$target" > /dev/null; then
        fail "gałąź $branch ma teraz nazwę $target, ale lokalna gałąź $target już istnieje — wymagana ręczna decyzja"
    fi
    info "Gałąź $branch ma teraz nazwę $target — zmiana nazwy lokalnej gałęzi"
    git branch -m "$branch" "$target"
    git branch --set-upstream-to="origin/$target" > /dev/null
}

http_code() {
    curl -s -o /dev/null -w '%{http_code}' -A 'Mozilla/5.0 (ggb-deploy)' "http://localhost:$PORT/" || true
}

# Cała logika w funkcji: bash wczytuje ją w całości, więc aktualizacja tego pliku przez git w trakcie działania jest bezpieczna.
main() {
    local DRY_RUN=0 FORCE=0 NO_VERSION=0 SINCE="" arg
    for arg in "$@"; do
        case "$arg" in
            --dry-run) DRY_RUN=1 ;;
            --force) FORCE=1 ;;
            --bez-wersji) NO_VERSION=1 ;;
            --since=*) SINCE=${arg#--since=} ;;
            *) echo "Nieznana opcja: $arg" >&2; exit 2 ;;
        esac
    done

    cd "$(dirname "$0")/.."

    [ -f .env ] || fail "brak pliku .env w $(pwd)"
    [ -f docker-compose.yml ] || fail "brak docker-compose.yml w $(pwd)"

    local PROJECT BRANCH WEB
    PROJECT=$(env_value COMPOSE_PROJECT_NAME)
    PORT=$(env_value BUILDER_PORT)
    WEB="${PROJECT}_web"
    [ -n "$(git branch --show-current)" ] || fail "repozytorium nie jest na żadnej gałęzi"

    info "Pobieranie zmian z GitHuba"
    git fetch --prune origin
    rename_branch
    BRANCH=$(git branch --show-current)
    git rev-parse --abbrev-ref '@{u}' >/dev/null 2>&1 || fail "gałąź $BRANCH nie ma gałęzi zdalnej"

    info "Katalog: $(pwd) | gałąź: $BRANCH | projekt: $PROJECT"

    if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
        git status --short --untracked-files=no
        fail "na serwerze są lokalne zmiany w plikach śledzonych — wdrożenie przerwane"
    fi

    # --since: stan sprzed aktualizacji przekazany przez poprzednią wersję skryptu po jego samoaktualizacji
    local OLD NEW CHANGED
    OLD=$(git rev-parse "${SINCE:-HEAD}")
    NEW=$(git rev-parse '@{u}')

    if [ "$OLD" = "$NEW" ]; then
        echo "Brak nowych commitów (HEAD = $(git rev-parse --short HEAD))."
        [ "$FORCE" = 1 ] || exit 0
        CHANGED=""
    else
        git merge-base --is-ancestor "$OLD" "$NEW" \
            || fail "gałąź zdalna nie jest kontynuacją lokalnej (historia rozbieżna) — wymagana ręczna decyzja"
        echo "Nowe commity:"
        git log --oneline "$OLD..$NEW"
        CHANGED=$(git diff --name-only "$OLD" "$NEW")
    fi

    changed() { grep -qE "$1" <<< "$CHANGED"; }

    # Każde wdrożenie zmian kodu to nowa wersja buildera (web/app/config/builder_version.yaml). Pominięcie tylko
    # świadome (--bez-wersji); brak pliku w starszym stanie — pierwsze wdrożenie tego mechanizmu, bez kontroli.
    builder_version() {
        git show "$1:web/app/config/builder_version.yaml" 2>/dev/null \
            | sed -nE "s/^[[:space:]]*builder\.version:[[:space:]]*'?([^' ]+)'?.*/\1/p" || true
    }
    local CODE_CHANGED VER_OLD VER_NEW
    CODE_CHANGED=$(grep -E '^(web/app/|automation/)' <<< "$CHANGED" | grep -vE '^web/app/tests/' || true)
    VER_OLD=$(builder_version "$OLD")
    VER_NEW=$(builder_version "$NEW")
    if [ -n "$CODE_CHANGED" ] && [ -n "$VER_OLD" ]; then
        if [ "$VER_OLD" != "$VER_NEW" ]; then
            echo "Wersja buildera: $VER_OLD → $VER_NEW"
        elif [ "$NO_VERSION" = 1 ]; then
            echo "UWAGA: wersja buildera bez zmian ($VER_OLD) — wdrożenie z --bez-wersji"
        else
            fail "zmiany kodu bez podbicia builder.version ($VER_OLD) w web/app/config/builder_version.yaml — podbij wersję albo użyj --bez-wersji"
        fi
    fi

    local BUILD=() MANUAL=() COMPOSER=0 WEB_IMAGE_FILES
    changed '^automation/' && BUILD+=(automation)
    WEB_IMAGE_FILES=$(grep -E '^web/' <<< "$CHANGED" | grep -vE '^web/app/' || true)
    [ -n "$WEB_IMAGE_FILES" ] && BUILD+=(web)
    changed '^init/Dockerfile' && BUILD+=(init)
    changed '^db/' && MANUAL+=(db)
    changed '^arduino-cli/(Dockerfile|cli-config\.yml)' && MANUAL+=(arduino-cli)
    # Obraz platformio jest mały (PlatformIO z pip), pakiety platform są na wolumenie platformio_data
    changed '^platformio/Dockerfile' && BUILD+=(platformio)
    changed '^web/app/composer\.(json|lock)$' && COMPOSER=1

    info "Plan"
    echo "  przebudowa obrazów: ${BUILD[*]:-brak}"
    echo "  composer install:   $([ "$COMPOSER" = 1 ] && echo tak || echo nie)"
    echo "  migracje bazy, cache:clear, test HTTP na porcie $PORT"
    [ ${#MANUAL[@]} -eq 0 ] || echo "  UWAGA: zmieniono pliki usług ${MANUAL[*]} — przebuduj je ręcznie: docker compose build ${MANUAL[*]}"

    if [ "$DRY_RUN" = 1 ]; then
        info "Tryb --dry-run — koniec, niczego nie zmieniono"
        exit 0
    fi

    # Scheduler (worker) zatrzymany na czas wymiany kodu i cache — działający proces odwoływałby się do usuwanego
    # kontenera usług i kończył błędem. SIGTERM: messenger kończy bieżące zadanie (najdłużej 180 s).
    # Uruchamiany ponownie po cache:clear, a przy przerwaniu wdrożenia — w pułapce EXIT
    # (samo docker stop zostawiłoby go wyłączonego także po restarcie serwera).
    # GGB_SCHEDULER_STOPPED: zatrzymany już przez poprzednią wersję skryptu (samoaktualizacja przez exec gubi pułapkę)
    SCHEDULER="${PROJECT}_scheduler"
    SCHEDULER_STOPPED=${GGB_SCHEDULER_STOPPED:-0}
    if [ -n "$(docker ps -q --filter "name=^${SCHEDULER}\$")" ]; then
        info "Zatrzymanie schedulera na czas wdrożenia"
        SCHEDULER_STOPPED=1
        docker stop -t 180 "$SCHEDULER" > /dev/null
    fi
    if [ "$SCHEDULER_STOPPED" = 1 ]; then
        export GGB_SCHEDULER_STOPPED=1
        trap restore_scheduler EXIT
    fi

    if [ "$OLD" != "$NEW" ]; then
        info "Aktualizacja kodu do $(git rev-parse --short "$NEW")"
        git merge --ff-only --quiet '@{u}'
        if [ -z "$SINCE" ] && changed '^deploy/deploy\.sh$'; then
            info "Skrypt wdrożenia został zaktualizowany — uruchamiam nową wersję"
            exec ./deploy/deploy.sh --since="$OLD" $([ "$NO_VERSION" = 1 ] && echo --bez-wersji)
        fi
        if [ -n "$(docker ps -q --filter "name=^${WEB}\$")" ]; then
            # Zapisany kontener usług pochodzi sprzed aktualizacji kodu (w prod Symfony nie przebudowuje go sam)
            # i może odwoływać się do usuniętych klas — każda komenda konsoli kończyłaby się błędem
            docker exec "$WEB" sh -c 'rm -rf var/cache/${APP_ENV:-prod}'
            # Autoloader zgodny z nowym kodem od razu (działający kontener korzysta z podmontowanego katalogu)
            if [ "$COMPOSER" = 1 ]; then
                info "composer install (działający kontener)"
                docker exec "$WEB" composer install --no-interaction --no-progress
            fi
        fi
    fi

    # Wspólny katalog miejsc kompilacji (docker-compose.yml, automation) zakładany tutaj — Docker ze snapa nie tworzy
    # brakujących katalogów montowania poza swoim obszarem
    local slots
    slots=$(env_value COMPILE_SLOTS_DIR || true)
    mkdir -p "${slots:-../ggb-compile-slots}"

    # Twarde limity kontenerów kompilacji dobrane do maszyny (rdzenie − 2, 60% pamięci) — dopisywane do .env, gdy ich
    # tam nie ma, żeby każde docker compose up (także ręczne) dawało te same limity. Pusta wartość = bez limitu
    if ! grep -qE '^COMPILE_CPUS=' .env || ! grep -qE '^COMPILE_MEM_LIMIT=' .env; then
        local cpus mem
        cpus=$(( $(nproc) - 2 ))
        [ "$cpus" -ge 1 ] || cpus=1
        mem="$(( $(awk '/^MemTotal:/ {print $2}' /proc/meminfo) * 6 / 10 / 1024 ))m"
        info "Limity kontenerów kompilacji w .env: COMPILE_CPUS=$cpus, COMPILE_MEM_LIMIT=$mem"
        {
            echo
            echo "# Limity kontenerów kompilacji (arduino-cli, platformio) dopisane przez deploy.sh $(date '+%F'); puste = bez limitu"
            grep -qE '^COMPILE_CPUS=' .env || echo "COMPILE_CPUS=$cpus"
            grep -qE '^COMPILE_MEM_LIMIT=' .env || echo "COMPILE_MEM_LIMIT=$mem"
        } >> .env
    fi

    if [ ${#BUILD[@]} -gt 0 ]; then
        info "Przebudowa obrazów: ${BUILD[*]}"
        docker compose build -q "${BUILD[@]}"
    fi

    # Bez schedulera — startuje dopiero po cache:clear
    info "Uruchomienie kontenerów"
    docker compose up -d $(docker compose config --services | grep -vx scheduler)

    # Serwer WWW startuje po composer install w kontenerze; kod 200 wymagany dopiero po migracjach (świeża baza daje 500).
    info "Oczekiwanie na serwer WWW (port $PORT)"
    local code=000 _
    for _ in $(seq 1 100); do
        code=$(http_code)
        case "$code" in 000|502|503) sleep 3 ;; *) break ;; esac
    done
    case "$code" in 000|502|503) fail "serwer WWW nie odpowiada (HTTP $code)" ;; esac

    if [ "$COMPOSER" = 1 ]; then
        info "composer install"
        docker exec "$WEB" composer install --no-interaction --no-progress
    fi

    # Ping przez TCP: podczas mariadb-upgrade działa tymczasowy serwer bez sieci, niedostępny dla aplikacji.
    info "Oczekiwanie na bazę danych"
    local db_ok=0
    for _ in $(seq 1 90); do
        if docker exec "${PROJECT}_db" sh -c 'A=$(command -v mariadb-admin || command -v mysqladmin); "$A" ping -h 127.0.0.1 --protocol=tcp -uroot -p"$MYSQL_ROOT_PASSWORD" --silent' > /dev/null 2>&1; then
            db_ok=1
            break
        fi
        sleep 2
    done
    [ "$db_ok" = 1 ] || fail "baza danych ${PROJECT}_db nie odpowiada"

    info "Migracje bazy"
    docker exec "$WEB" php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

    # Zapisany kontener usług pochodzi sprzed aktualizacji kodu — w prod Symfony nie przebudowuje go sam
    docker exec "$WEB" sh -c 'rm -rf var/cache/${APP_ENV:-prod}'
    info "Czyszczenie cache"
    docker exec "$WEB" php bin/console cache:clear

    info "Uruchomienie schedulera"
    docker compose up -d scheduler
    SCHEDULER_STOPPED=0
    unset GGB_SCHEDULER_STOPPED

    # Awaria GitHuba nie blokuje wdrożenia — ostrzeżenie i powiadomienie administracyjne (mail.admin)
    # W kontenerze scheduler (dostęp do Dockera — kopiowanie partycji do arduino_cli), awaryjnie w web
    info "Synchronizacja źródeł GUI-Generic"
    local SYNC="${PROJECT}_scheduler"
    [ -n "$(docker ps -q --filter "name=^${SYNC}\$")" ] || SYNC="$WEB"
    docker exec "$SYNC" php bin/console app:sources:sync --actor=deploy \
        || echo "  UWAGA: synchronizacja źródeł nie powiodła się — szczegóły w panelu (Stan) i w dzienniku"

    # Ponowienia: po odtworzeniu kontenera usług Apache przez chwilę korzysta ze starego pliku w opcache
    info "Test HTTP"
    for _ in $(seq 1 15); do
        code=$(http_code)
        [ "$code" = 200 ] && break
        sleep 2
    done
    [ "$code" = 200 ] || fail "strona główna zwraca HTTP $code"
    echo "Strona główna: HTTP $code"

    # ESP Web Tools (instalacja firmware z przeglądarki)
    code=$(curl -s -o /dev/null -w '%{http_code}' -A 'Mozilla/5.0 (ggb-deploy)' "http://localhost:$PORT/esp-web-tools/install-button.js" || true)
    [ "$code" = 200 ] || fail "ESP Web Tools: /esp-web-tools/install-button.js zwraca HTTP $code"
    echo "ESP Web Tools: HTTP $code"

    # Strona /firmware bez przekierowań — pusty katalog public/firmware (pozostałość po usuniętym index.php)
    # powoduje pętlę 301 /firmware ↔ /firmware/
    code=$(curl -s -o /dev/null -w '%{http_code}' -A 'Mozilla/5.0 (ggb-deploy)' "http://localhost:$PORT/firmware" || true)
    [ "$code" = 200 ] || fail "strona /firmware zwraca HTTP $code (pusty katalog web/app/public/firmware?)"
    echo "Strona /firmware: HTTP $code"

    if [ -n "$(docker ps -q --filter "name=^${PROJECT}_scheduler\$")" ]; then
        echo "Scheduler: działa"
    else
        echo "  UWAGA: kontener ${PROJECT}_scheduler nie działa — zadania harmonogramu nie są wykonywane"
    fi

    info "Wdrożenie zakończone: $BRANCH @ $(git rev-parse --short HEAD)"
}

main "$@"
exit
