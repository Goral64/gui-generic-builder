#!/usr/bin/env bash
# GUI-Generic Builder — zarządzanie instalacją.
# Instalacja od zera, uruchamianie usług, kopie zapasowe, konsola Symfony, aktualizacja.
#
# Użycie: ./ggb.sh <polecenie> [argumenty]        (./ggb.sh help — opis poleceń)
# Skrypt działa w katalogu instalacji; polecenie „install” można uruchomić z dowolnego miejsca.
set -euo pipefail

REPO_DEFAULT="https://github.com/Goral64/gui-generic-builder.git"
BRANCH_OLD="main"
BRANCH_NEW="new-gg"

# Usługi, których zatrzymanie lub przebudowa przerywa trwającą kompilację
SENSITIVE_SERVICES=" automation arduino-cli platformio "

info() { printf '\n==> %s\n' "$*"; }
ok()   { printf '    %s\n' "$*"; }
warn() { printf '    UWAGA: %s\n' "$*" >&2; }
fail() { printf '\nBŁĄD: %s\n' "$*" >&2; exit 1; }

confirm() {
    local answer
    read -r -p "$1 [t/N]: " answer
    [[ "$answer" =~ ^[TtYy]$ ]]
}

env_value() {
    [ -f "$DIR/.env" ] || return 0
    { grep -E "^$1=" "$DIR/.env" || true; } | tail -n 1 | cut -d= -f2- | sed -E 's/^["'\'']|["'\'']$//g'
}

# Katalog instalacji = katalog skryptu (ggb.sh leży w katalogu głównym projektu)
DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)

require_project() {
    [ -f "$DIR/docker-compose.yml" ] || fail "to nie jest katalog instalacji buildera ($DIR) — brak docker-compose.yml"
    [ -f "$DIR/.env" ] || fail "brak pliku .env w $DIR (wzór: .env.example)"
    PROJECT=$(env_value COMPOSE_PROJECT_NAME)
    PORT=$(env_value BUILDER_PORT)
    [ -n "$PROJECT" ] || fail "w .env brakuje COMPOSE_PROJECT_NAME"
    WEB="${PROJECT}_web"
    SCHEDULER="${PROJECT}_scheduler"
    DB="${PROJECT}_db"
}

# Wspólny katalog miejsc kompilacji obu builderów (docker-compose.yml: COMPILE_SLOTS_DIR, domyślnie obok katalogu
# projektu). Zakładany przed docker compose — Docker ze snapa nie tworzy brakujących katalogów montowania
slots_dir() {
    local slots
    slots=$(env_value COMPILE_SLOTS_DIR)
    (cd "$DIR" && mkdir -p "${slots:-../ggb-compile-slots}")
}

compose() { slots_dir; (cd "$DIR" && docker compose "$@"); }

running() { [ -n "$(docker ps -q --filter "name=^$1\$")" ]; }

# Liczba plików pasujących do wzorca. Bez „ls | wc -l”: przy braku dopasowań ls kończy się kodem 2,
# co przy „set -o pipefail” przerywałoby skrypt bez żadnego komunikatu.
count_files() {
    local pattern=$1 file count=0
    shopt -s nullglob
    for file in $pattern; do
        count=$((count + 1))
    done
    shopt -u nullglob
    echo "$count"
}

# Liczba trwających kompilacji (pliki zleceń w app_data)
compilations() {
    count_files "$DIR/app_data/*bv*.sh.run"
}

# Czeka na zakończenie kompilacji; $1 = limit sekund (0 = nie czekaj)
wait_idle() {
    local limit=${1:-600} waited=0 count
    count=$(compilations)
    [ "$count" -eq 0 ] && return 0
    [ "$limit" -eq 0 ] && { warn "trwa kompilacji: $count — pomijam oczekiwanie (--force)"; return 0; }

    info "Czekam na zakończenie kompilacji (trwa: $count, limit ${limit}s)"
    while [ "$waited" -lt "$limit" ]; do
        sleep 10
        waited=$((waited + 10))
        count=$(compilations)
        [ "$count" -eq 0 ] && { ok "kolejka pusta po ${waited}s"; return 0; }
        [ $((waited % 60)) -eq 0 ] && ok "nadal trwa: $count (${waited}s)"
    done
    fail "po ${limit}s nadal trwają kompilacje ($count) — powtórz później albo użyj --force"
}

# Czy wśród podanych usług jest taka, której restart przerwie kompilację (brak usług = cały projekt)
touches_compilation() {
    [ $# -eq 0 ] && return 0
    local service
    for service in "$@"; do
        [[ "$SENSITIVE_SERVICES" == *" $service "* ]] && return 0
    done
    return 1
}

http_code() {
    curl -s -o /dev/null -w '%{http_code}' -A 'Mozilla/5.0 (ggb.sh)' --max-time 10 "$1" || true
}

# --- Weryfikacja konfiguracji ------------------------------------------------

# Ustawienia wymagane w .env (bez nich kontenery nie wstaną albo aplikacja nie będzie działać).
# WEB_TARGET, GRAV_DIR i BACKUP_DIR mają w docker-compose.yml wartości domyślne — sprawdzana jest tylko poprawność.
ENV_REQUIRED="COMPOSE_PROJECT_NAME APP_DATA MYSQL_ROOT_PASSWORD MYSQL_DATABASE MYSQL_USER MYSQL_PASSWORD DB_PORT BUILDER_PORT BUILDER_PORT2 SETTINGS_ENCRYPTION_KEY"

# Sprawdza kompletność .env i web/app/.env w katalogu $1. Wypisuje wszystkie braki naraz.
check_env() {
    local dir=$1 problems=() value key
    local saved_dir=$DIR
    DIR=$dir   # env_value czyta z $DIR

    if [ ! -f "$dir/.env" ]; then
        DIR=$saved_dir
        fail "brak pliku $dir/.env — skopiuj wzór: cp .env.example .env"
    fi

    for key in $ENV_REQUIRED; do
        value=$(env_value "$key")
        [ -n "$value" ] || problems+=("$key — brak wartości")
    done

    for key in BUILDER_PORT BUILDER_PORT2 DB_PORT; do
        value=$(env_value "$key")
        [ -z "$value" ] && continue
        case "$value" in
            ''|*[!0-9]*) problems+=("$key=$value — port musi być liczbą") ;;
            *) [ "$value" -ge 1 ] && [ "$value" -le 65535 ] || problems+=("$key=$value — port poza zakresem 1–65535") ;;
        esac
    done

    value=$(env_value APP_DATA)
    [ -z "$value" ] || [ "${value#/}" != "$value" ] || problems+=("APP_DATA=$value — ścieżka musi zaczynać się od /")

    value=$(env_value WEB_TARGET)
    case "$value" in
        ''|dev|prod) ;;
        *) problems+=("WEB_TARGET=$value — dozwolone wartości: dev, prod") ;;
    esac

    # Klucz szyfrowania sekretów: base64 z dokładnie 32 bajtów (app:settings:generate-key)
    value=$(env_value SETTINGS_ENCRYPTION_KEY)
    if [ -n "$value" ]; then
        local bytes
        bytes=$(printf '%s' "$value" | base64 -d 2> /dev/null | wc -c)
        [ "$bytes" = 32 ] || problems+=("SETTINGS_ENCRYPTION_KEY — nieprawidłowy klucz (oczekiwane 32 bajty w base64, jest $bytes)")
    fi

    value=$(env_value BACKUP_DIR)
    if [ -n "$value" ]; then
        mkdir -p "$value" 2> /dev/null || true
        [ -w "$value" ] || problems+=("BACKUP_DIR=$value — katalog nie istnieje albo nie ma prawa zapisu")
    fi

    # Konfiguracja aplikacji Symfony
    local app_env="$dir/web/app/.env"
    if [ ! -f "$app_env" ]; then
        problems+=("brak pliku web/app/.env — skopiuj wzór: cp web/app/.env.dist web/app/.env")
    else
        grep -qE '^APP_ENV=(dev|prod|test)$' "$app_env" || problems+=("web/app/.env — brak poprawnego APP_ENV (dev, prod albo test)")
        # PHP pod Apache nie czyta zmiennych kontenera — hasło musi być w pliku i zgodne z .env
        local db_pass occurrences
        db_pass=$(env_value MYSQL_PASSWORD)
        occurrences=$(grep -c '^DATABASE_URL=' "$app_env" || true)
        if [ "$occurrences" != "1" ]; then
            problems+=("web/app/.env — DATABASE_URL występuje $occurrences razy (powinien dokładnie raz)")
        elif ! grep -qE '^DATABASE_URL="mysql://[^:]+:[^@]+@db:3306/[^?"]+\?[^"]*"$' "$app_env"; then
            problems+=("web/app/.env — DATABASE_URL ma nieprawidłową postać")
        elif [ -n "$db_pass" ] && ! grep -Fq ":${db_pass}@db:3306/" "$app_env"; then
            problems+=("web/app/.env — DATABASE_URL nie zawiera hasła z MYSQL_PASSWORD (aplikacja nie połączy się z bazą)")
        fi
        [ -r "$app_env" ] && [ "$(stat -c '%a' "$app_env")" != "600" ]             || problems+=("web/app/.env — prawa 600 uniemożliwiają odczyt przez serwer WWW w kontenerze (użyj 644)")
    fi

    DIR=$saved_dir

    if [ ${#problems[@]} -gt 0 ]; then
        info "Konfiguracja wymaga uzupełnienia ($dir/.env)"
        printf '    - %s\n' "${problems[@]}"
        return 1
    fi
    return 0
}

cmd_check() {
    require_project
    info "Weryfikacja konfiguracji: $DIR"
    check_env "$DIR" || fail "popraw powyższe ustawienia i uruchom ponownie"
    ok "wszystkie wymagane ustawienia są na miejscu"
}

# --- Polecenia ---------------------------------------------------------------

cmd_start() {
    require_project
    info "Uruchamianie: ${*:-wszystkie usługi} (projekt $PROJECT)"
    compose up -d "$@"
    cmd_status
}

cmd_stop() {
    require_project
    local force=$1; shift
    touches_compilation "$@" && wait_idle "$force"
    info "Zatrzymywanie: ${*:-wszystkie usługi}"
    compose stop "$@"
    compose ps
}

cmd_restart() {
    require_project
    local force=$1; shift
    touches_compilation "$@" && wait_idle "$force"
    info "Restart: ${*:-wszystkie usługi}"
    if [ $# -eq 0 ]; then
        compose restart
    else
        compose restart "$@"
    fi
    cmd_status
}

cmd_status() {
    require_project
    info "Instalacja: $DIR (projekt $PROJECT)"
    if [ -d "$DIR/.git" ] || [ -f "$DIR/.git" ]; then
        ok "gałąź: $(git -C "$DIR" branch --show-current) @ $(git -C "$DIR" rev-parse --short HEAD)"
    fi
    compose ps

    info "Sprawdzenie"
    if [ -n "$PORT" ]; then
        ok "strona:      HTTP $(http_code "http://localhost:$PORT/")"
        ok "ESP Web Tools: HTTP $(http_code "http://localhost:$PORT/esp-web-tools/install-button.js")"
        ok "panel:       HTTP $(http_code "http://localhost:$PORT/set-panel") (401 = działa, wymaga logowania)"
    fi
    running "$SCHEDULER" && ok "scheduler:   działa" || warn "scheduler nie działa — zadania harmonogramu nie są wykonywane"
    ok "kompilacje w toku: $(compilations), w kolejce: $(count_files "$DIR/app_data/*bv*.sh")"
    ok "dysk: $(df -h "$DIR" | awk 'NR==2 {print $4 " wolne z " $2 " (" $5 " zajęte)"}')"
}

cmd_logs() {
    require_project
    compose logs -f --tail=100 "$@"
}

cmd_console() {
    require_project
    running "$WEB" || fail "kontener $WEB nie działa"
    local tty=(-i)
    [ -t 0 ] && tty=(-it)
    docker exec "${tty[@]}" "$WEB" php bin/console "$@"
}

cmd_backup() {
    require_project
    if running "$SCHEDULER"; then
        info "Kopia zapasowa (scheduler)"
        docker exec "$SCHEDULER" php bin/console app:backup:database "$@"
        return
    fi

    # Awaryjnie, gdy aplikacja nie działa: zrzut wprost z kontenera bazy
    warn "kontener $SCHEDULER nie działa — kopia awaryjna bez aplikacji"
    running "$DB" || fail "kontener $DB też nie działa — kopii nie da się wykonać"
    local dir stamp
    dir="$(backup_dir)/$(date +%F)"
    stamp=$(date +%Y%m%d-%H%M)
    mkdir -p "$dir"
    docker exec "$DB" sh -c 'mariadb-dump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --quick "$MYSQL_DATABASE"' \
        | gzip > "$dir/${PROJECT}-${stamp}.sql.gz"
    [ -s "$dir/${PROJECT}-${stamp}.sql.gz" ] || fail "zrzut bazy jest pusty"
    tar czf "$dir/${PROJECT}-${stamp}.env.tgz" -C "$DIR" --transform 's|^\.env$|env-projekt|' \
        --transform 's|^web/app/\.env$|env-web-app|' .env web/app/.env 2>/dev/null || true
    chmod 600 "$dir/${PROJECT}-${stamp}."*
    ok "kopia: $dir/${PROJECT}-${stamp}.sql.gz ($(du -h "$dir/${PROJECT}-${stamp}.sql.gz" | cut -f1))"
}

backup_dir() {
    local configured
    configured=$(env_value BACKUP_DIR)
    [ -n "$configured" ] && { echo "$configured"; return; }
    echo "$DIR/backups"
}

cmd_upgrade() {
    require_project
    local force=$1
    [ -x "$DIR/deploy/deploy.sh" ] || fail "brak skryptu $DIR/deploy/deploy.sh"

    check_env "$DIR" || fail "konfiguracja jest niekompletna — aktualizacja przerwana"
    wait_idle "$force"
    cmd_backup
    info "Aktualizacja kodu i kontenerów"
    (cd "$DIR" && ./deploy/deploy.sh) || fail "aktualizacja nie powiodła się — kod i kopia zapasowe pozostają bez zmian"

    info "Gotowe"
    ok "obrazy db, arduino-cli i platformio nie są przebudowywane automatycznie —"
    ok "jeśli zmieniły się ich pliki, uruchom: ./ggb.sh rebuild <usługa>"
}

cmd_rebuild() {
    require_project
    local force=$1; shift
    [ $# -ge 1 ] || fail "podaj usługę do przebudowy, np. ./ggb.sh rebuild arduino-cli"

    touches_compilation "$@" && wait_idle "$force"
    cmd_backup
    info "Przebudowa obrazów: $*"
    compose build "$@"
    compose up -d "$@"
    cmd_status
}

# --- Instalacja od zera ------------------------------------------------------

install_docker() {
    if command -v docker > /dev/null && docker compose version > /dev/null 2>&1; then
        ok "Docker: $(docker --version | cut -d, -f1), $(docker compose version --short)"
        return
    fi

    info "Docker nie jest zainstalowany"
    confirm "Zainstalować Docker Engine i Compose z oficjalnego repozytorium (wymaga sudo)?" \
        || fail "bez Dockera nie da się uruchomić buildera"

    sudo apt-get update
    sudo apt-get install -y ca-certificates curl gnupg
    sudo install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg | sudo gpg --dearmor -o /etc/apt/keyrings/docker.gpg
    sudo chmod a+r /etc/apt/keyrings/docker.gpg
    echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
        | sudo tee /etc/apt/sources.list.d/docker.list > /dev/null
    sudo apt-get update
    sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin

    sudo usermod -aG docker "$USER"
    warn "dodano użytkownika do grupy docker — wyloguj się i zaloguj ponownie, potem uruchom instalację jeszcze raz"
    exit 0
}

install_key() {
    local key=~/.ssh/ggb_deploy_ed25519 port=22 host=github.com

    if [ ! -f "$key" ]; then
        info "Klucz wdrożeniowy dla tej instalacji"
        mkdir -p ~/.ssh && chmod 700 ~/.ssh
        ssh-keygen -t ed25519 -f "$key" -N '' -C "ggb-deploy@$(hostname)"
    fi

    if ! grep -q '^Host github-ggb$' ~/.ssh/config 2> /dev/null; then
        confirm "Czy połączenia na port 22 do GitHuba są blokowane (jak na serwerze produkcyjnym)?" \
            && { port=443; host=ssh.github.com; }
        cat >> ~/.ssh/config <<CONFIG

Host github-ggb
    Hostname $host
    Port $port
    User git
    IdentityFile $key
    IdentitiesOnly yes
CONFIG
        chmod 600 ~/.ssh/config
        ok "dodano wpis github-ggb (${host}:${port}) do ~/.ssh/config"
    fi

    echo
    echo "Dodaj ten klucz publiczny jako deploy key (tylko odczyt) w ustawieniach repozytorium"
    echo "${GGB_REPO} (Settings → Deploy keys):"
    echo
    cat "$key.pub"
    echo
    read -r -p "Naciśnij Enter, gdy klucz będzie dodany… " _ || true

    # GitHub kończy takie połączenie kodem 1 („does not provide shell access”) — liczy się treść odpowiedzi
    local odpowiedz
    odpowiedz=$(ssh -n -o StrictHostKeyChecking=accept-new -T git@github-ggb 2>&1 || true)
    [[ "$odpowiedz" == *"successfully authenticated"* ]] \
        || fail "GitHub nie przyjął klucza — sprawdź wpis w Deploy keys i spróbuj ponownie ($odpowiedz)"
    ok "dostęp do repozytorium działa"
}

# Hasło bez znaków wymagających cytowania w .env i w adresie DATABASE_URL
random_password() {
    local value
    value=$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9')
    echo "${value:0:24}"
}

generate_env() {
    local target=$1 branch=$2 project=$3 port=$4 port2=$5 db_port=$6 backup=$7
    local root_pass app_pass secret

    root_pass=$(random_password)
    app_pass=$(random_password)
    secret=$(openssl rand -base64 32)

    sed -e "s|^COMPOSE_PROJECT_NAME=.*|COMPOSE_PROJECT_NAME=$project|" \
        -e "s|^MYSQL_ROOT_PASSWORD=.*|MYSQL_ROOT_PASSWORD=$root_pass|" \
        -e "s|^MYSQL_PASSWORD=.*|MYSQL_PASSWORD=$app_pass|" \
        -e "s|^DB_PORT=.*|DB_PORT=$db_port|" \
        -e "s|^BUILDER_PORT=.*|BUILDER_PORT=$port|" \
        -e "s|^BUILDER_PORT2=.*|BUILDER_PORT2=$port2|" \
        -e "s|^SETTINGS_ENCRYPTION_KEY=.*|SETTINGS_ENCRYPTION_KEY=$secret|" \
        -e "s|^WEB_TARGET=.*|WEB_TARGET=prod|" \
        -e "s|^XDEBUG_MODE=.*|XDEBUG_MODE=off|" \
        -e "s|^BACKUP_DIR=.*|BACKUP_DIR=$backup|" \
        "$target/.env.example" > "$target/.env"
    chmod 600 "$target/.env"

    # DATABASE_URL musi być w pliku: PHP pod Apache nie czyta zmiennych środowiskowych kontenera
    local database_url="mysql://ggbuilder:${app_pass}@db:3306/ggbuilder?serverVersion=mariadb-12.3.3&charset=utf8mb4"
    sed -e "s|^APP_ENV=.*|APP_ENV=prod|" \
        -e "s|^APP_SECRET=.*|APP_SECRET=$(openssl rand -hex 16)|" \
        -e "/^DATABASE_URL=/d" \
        "$target/web/app/.env.dist" > "$target/web/app/.env"
    # Dopisywane po sed: znak & w adresie bazy jest dla sed znakiem specjalnym (wstawia całe dopasowanie)
    printf 'DATABASE_URL="%s"\n' "$database_url" >> "$target/web/app/.env"
    # Czytany przez Apache (www-data) w kontenerze — nie może być 600.
    # Sekrety są w głównym .env (600) i przekazywane przez środowisko kontenera.
    chmod 644 "$target/web/app/.env"

    ok "utworzono .env (projekt $project, port $port, gałąź $branch)"
    ok "hasła bazy i klucz szyfrowania zapisane w $target/.env — zrób kopię poza serwerem"
}

cmd_install() {
    info "Instalacja GUI-Generic Builder"
    [ "$(id -u)" -ne 0 ] || fail "nie uruchamiaj instalacji jako root — użyj zwykłego konta z prawem do sudo"

    install_docker
    command -v git > /dev/null || { confirm "Zainstalować gita?" && sudo apt-get install -y git; }
    command -v openssl > /dev/null || fail "brak polecenia openssl (apt-get install openssl)"

    # Klucz wdrożeniowy tylko dla repozytorium prywatnego podanego w GGB_REPO jako adres SSH (git@github-ggb:…)
    if [[ "${GGB_REPO:-}" == git@* ]]; then
        install_key
    fi

    local wersja branch target project port port2 db_port backup input
    echo
    read -r -p "Która wersja buildera? [1] stara (gałąź $BRANCH_OLD)  [2] nowa (gałąź $BRANCH_NEW): " wersja || true
    case "$wersja" in
        2) branch=$BRANCH_NEW; project=ggb_new; port=82;  port2=8032; db_port=8307 ;;
        *) branch=$BRANCH_OLD; project=ggb;     port=80;  port2=8030; db_port=8306 ;;
    esac

    # Gałąź rozwojową instaluje się zmienną GGB_BRANCH (np. do sprawdzenia zmian przed wydaniem)
    branch=${GGB_BRANCH:-$branch}

    read -r -p "Katalog instalacji [$HOME/gui-generic-builder]: " target || true
    target=${target:-$HOME/gui-generic-builder}
    read -r -p "Nazwa projektu Docker Compose [$project]: " input || true;  project=${input:-$project}
    read -r -p "Port strony [$port]: " input || true;  port=${input:-$port}
    read -r -p "Port dodatkowy [$port2]: " input || true;  port2=${input:-$port2}
    read -r -p "Port bazy danych [$db_port]: " input || true;  db_port=${input:-$db_port}
    read -r -p "Katalog kopii zapasowych [$HOME/ggb-backup]: " input || true;  backup=${input:-$HOME/ggb-backup}

    [ -e "$target" ] && fail "katalog $target już istnieje — usuń go lub podaj inny"

    info "Pobieranie kodu (gałąź $branch)"
    git clone --branch "$branch" "${GGB_REPO:-$REPO_DEFAULT}" "$target"

    info "Konfiguracja"
    mkdir -p "$backup"
    # Katalog dokumentacji montowany pod /guide (pusty, dopóki nie zostanie ustawiony GRAV_DIR)
    mkdir -p "$target/app_data/guide"
    generate_env "$target" "$branch" "$project" "$port" "$port2" "$db_port" "$backup"

    info "Weryfikacja konfiguracji przed instalacją"
    check_env "$target" || fail "konfiguracja w $target/.env jest niekompletna — popraw ją i uruchom: cd $target && ./ggb.sh install"
    ok "plik .env kompletny"

    info "Budowanie obrazów — potrwa kilkanaście minut (arduino-cli pobiera rdzenie)"
    (cd "$target" && docker compose build)

    info "Uruchamianie"
    (DIR=$target; slots_dir)
    (cd "$target" && docker compose up -d)

    info "Baza danych"
    local waited=0
    until docker exec "${project}_db" sh -c 'A=$(command -v mariadb-admin || command -v mysqladmin); "$A" ping -h 127.0.0.1 --protocol=tcp -uroot -p"$MYSQL_ROOT_PASSWORD" --silent' > /dev/null 2>&1; do
        sleep 3; waited=$((waited + 3))
        [ "$waited" -gt 180 ] && fail "baza danych nie wstała w 3 minuty — sprawdź: docker compose logs db"
    done
    docker exec "${project}_web" php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

    info "Źródła GUI-Generic"
    local repository branch_gg token
    if [ "$branch" = "$BRANCH_NEW" ]; then
        repository="https://github.com/krycha88/GUI-Generic-NX"; branch_gg="main"
    else
        repository="https://github.com/krycha88/GUI-Generic"; branch_gg="master"
    fi
    read -r -p "Repozytorium GUI-Generic [$repository]: " input || true; repository=${input:-$repository}
    read -r -p "Gałąź [$branch_gg]: " input || true; branch_gg=${input:-$branch_gg}
    read -rs -p "Token dostępu (Enter = repozytorium publiczne): " token || true; echo

    docker exec "${project}_web" php bin/console app:settings:set github.repository "$repository"
    docker exec "${project}_web" php bin/console app:settings:set github.branch "$branch_gg"
    if [ -n "$token" ]; then
        printf '%s' "$token" | docker exec -i "${project}_web" php bin/console app:settings:set github.token --stdin
    fi

    # Pobranie źródeł — bez nich strona nie ruszy (wersje i opcje buildera czytane są z repozytorium)
    docker exec "${project}_scheduler" php bin/console app:sources:sync --actor=instalacja \
        || warn "nie udało się pobrać źródeł — sprawdź ustawienia w panelu i uruchom: ./ggb.sh console app:sources:sync"

    # Listy rdzeni i płytek (w świeżej instalacji jeszcze ich nie ma; potem odnawia je harmonogram).
    # Wymagają dostępu do Dockera, więc uruchamiane w kontenerze scheduler.
    info "Listy rdzeni i płytek Arduino"
    docker exec "${project}_scheduler" php bin/console app:arduino:cores \
        || warn "nie udało się zapisać listy rdzeni w bazie — uruchom później: ./ggb.sh console app:arduino:cores"
    docker exec "${project}_scheduler" php bin/console app:arduino:boards \
        || warn "nie udało się zapisać listy płytek w bazie — uruchom później: ./ggb.sh console app:arduino:boards"

    info "Konto administratora panelu (supervisor)"
    local login password
    read -r -p "Login supervisora [admin]: " login || true; login=${login:-admin}
    read -rs -p "Hasło supervisora: " password || true; echo
    # Hasło przez stdin — działa także bez terminala (instalacja z potoku odpowiedzi)
    printf '%s' "$password" | docker exec -i "${project}_web" php bin/console app:admin:create "$login" "Supervisor" --stdin
    docker exec "${project}_web" php bin/console app:admin:supervisor "$login"

    info "Gotowe"
    ok "katalog:  $target"
    ok "strona:   http://localhost:$port/"
    ok "panel:    http://localhost:$port/set-panel  (login $login)"
    ok "kopie:    $backup"
    echo
    ok "Źródła GUI-Generic: $repository ($branch_gg)"
    ok "Do uzupełnienia w panelu: poczta (mail.*), reCAPTCHA (recaptcha.*), ewentualnie fork i gałąź testowa."
    ok "Dalsze zarządzanie: cd $target && ./ggb.sh status"
}

# --- Pomoc i wybór polecenia -------------------------------------------------

cmd_help() {
    cat <<'POMOC'
GUI-Generic Builder — zarządzanie instalacją

Użycie: ./ggb.sh <polecenie> [argumenty] [--force]

  install                 instalacja od zera (Docker, kod, .env, baza, konto supervisora)
  start [usługa…]         uruchomienie wszystkich usług albo wybranych
  stop [usługa…]          zatrzymanie (czeka na koniec kompilacji)
  restart [usługa…]       restart (czeka na koniec kompilacji)
  status                  stan usług, kody HTTP strony i panelu, kolejka kompilacji, miejsce na dysku
  check                   weryfikacja kompletności .env i web/app/.env
  logs [usługa]           podgląd logów na żywo
  console <argumenty>     php bin/console w kontenerze web, np. ./ggb.sh console app:settings:list
  backup [--no-env]       kopia bazy i plików .env (z usuwaniem kopii starszych niż backup.keep_days)
  upgrade                 kopia zapasowa i aktualizacja kodu oraz kontenerów (deploy/deploy.sh)
  rebuild <usługa…>       ręczna przebudowa obrazu (db, arduino-cli, platformio)
  help                    ta pomoc

  --force                 nie czekaj na zakończenie kompilacji (przerwie trwające zlecenia)

Przykłady:
  ./ggb.sh status
  ./ggb.sh console app:settings:list schedule
  ./ggb.sh restart web scheduler
  ./ggb.sh rebuild arduino-cli
POMOC
}

main() {
    [ $# -ge 1 ] || { cmd_help; exit 2; }

    local command=$1; shift
    local force=600 args=()
    for arg in "$@"; do
        case "$arg" in
            --force) force=0 ;;
            *) args+=("$arg") ;;
        esac
    done

    case "$command" in
        install)          cmd_install ;;
        start)            cmd_start "${args[@]+"${args[@]}"}" ;;
        stop)             cmd_stop "$force" "${args[@]+"${args[@]}"}" ;;
        restart)          cmd_restart "$force" "${args[@]+"${args[@]}"}" ;;
        status)           cmd_status ;;
        check)            cmd_check ;;
        logs)             cmd_logs "${args[@]+"${args[@]}"}" ;;
        console)          cmd_console "${args[@]+"${args[@]}"}" ;;
        backup)           cmd_backup "${args[@]+"${args[@]}"}" ;;
        upgrade)          cmd_upgrade "$force" ;;
        rebuild)          cmd_rebuild "$force" "${args[@]+"${args[@]}"}" ;;
        help|-h|--help)   cmd_help ;;
        *)                echo "Nieznane polecenie: $command" >&2; cmd_help; exit 2 ;;
    esac
}

main "$@"
