#!/usr/bin/env bash
# GUI-Generic Builder — zarządzanie instalacją.
# Instalacja od zera, uruchamianie usług, kopie zapasowe, konsola Symfony, aktualizacja, usunięcie.
#
# Użycie: ./ggb.sh <polecenie> [argumenty]        (./ggb.sh help — opis poleceń)
# Skrypt działa w katalogu instalacji; polecenie „install” można uruchomić z dowolnego miejsca.
set -euo pipefail

REPO_DEFAULT="https://github.com/Goral64/gui-generic-builder.git"
BRANCH_OLD="old-gg"
BRANCH_NEW="main"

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

# Wersje buildera: gałąź, katalog, projekt Docker Compose, porty (strona, dodatkowy, baza), repozytoria firmware
# (pierwsze — domyślne, drugie — fork) i opis w jednym zdaniu
variant_branch()  { [ "$1" = new ] && echo "$BRANCH_NEW" || echo "$BRANCH_OLD"; }
variant_dir()     { [ "$1" = new ] && echo "$HOME/gui-generic-builder-new" || echo "$HOME/gui-generic-builder"; }
variant_project() { [ "$1" = new ] && echo ggb_new || echo ggb; }
variant_ports()   { [ "$1" = new ] && echo "82 8032 8307" || echo "80 8030 8306"; }
variant_repos()   {
    if [ "$1" = new ]; then
        echo "https://github.com/krycha88/GUI-Generic-NX https://github.com/Goral64/GUI-Generic-NX"
    else
        echo "https://github.com/krycha88/GUI-Generic https://github.com/Goral64/GUI-Generic"
    fi
}
variant_name()    { [ "$1" = new ] && echo "nowa (GUI-Generic NX)" || echo "stara (GUI-Generic)"; }

# Miejsce na obrazy, rdzenie Arduino i źródła jednej wersji; PlatformIO dokłada swoje pakiety
DISK_PER_VERSION_GB=20
DISK_PLATFORMIO_GB=15
RAM_MIN_GB=4
PASSWORD_MIN=12

# Kroki instalacji zapisywane w <katalog>/.ggb-install — przerwaną instalację można dokończyć
step_done() { grep -qx "$2" "$1/.ggb-install" 2> /dev/null; }
step_mark() { echo "$2" >> "$1/.ggb-install"; }

# Pytanie z wartością domyślną (Enter = domyślna); odpowiedź na standardowym wyjściu
ask() {
    local answer=''
    read -r -p "$1 [$2]: " answer || true
    echo "${answer:-$2}"
}

# Wybór z ponumerowanej listy: choose "pytanie" domyślna opcja1 opcja2 …; numer na standardowym wyjściu
choose() {
    local question=$1 default=$2 answer index=1 option
    shift 2
    echo >&2
    for option in "$@"; do
        printf '  [%d] %s\n' "$index" "$option" >&2
        index=$((index + 1))
    done
    while true; do
        answer=$(ask "$question" "$default")
        [[ "$answer" =~ ^[0-9]+$ ]] && [ "$answer" -ge 1 ] && [ "$answer" -le $# ] && { echo "$answer"; return; }
        echo "    Wpisz numer od 1 do $#." >&2
    done
}

port_busy() {
    if command -v ss > /dev/null; then
        ss -ltnH 2> /dev/null | awk '{print $4}' | grep -qE "[:.]$1\$"
    else
        (exec 3<> "/dev/tcp/127.0.0.1/$1") 2> /dev/null
    fi
}

# Pierwszy wolny port od podanego w górę, z pominięciem portów już przydzielonych w tej instalacji.
# Wywoływana w podpowłoce ($(…)), więc przydzielony port dopisuje do USED_PORTS wywołujący.
USED_PORTS=" "
free_port() {
    local port=$1
    while port_busy "$port" || [[ "$USED_PORTS" == *" $port "* ]]; do
        port=$((port + 1))
    done
    echo "$port"
}

install_docker() {
    if command -v docker > /dev/null && docker compose version > /dev/null 2>&1; then
        docker info > /dev/null 2>&1 || fail "Docker jest zainstalowany, ale to konto nie ma do niego dostępu.
       Dodaj je do grupy docker (sudo usermod -aG docker $USER), wyloguj się, zaloguj ponownie i uruchom instalację jeszcze raz."
        ok "Docker: $(docker --version | cut -d, -f1), Compose $(docker compose version --short)"
        return
    fi

    info "Docker nie jest zainstalowany"
    command -v apt-get > /dev/null || fail "automatyczna instalacja Dockera działa tylko na Ubuntu i Debianie — zainstaluj Docker Engine z wtyczką Compose samodzielnie (https://docs.docker.com/engine/install/) i uruchom instalację ponownie"
    confirm "Zainstalować Docker Engine i Compose z oficjalnego repozytorium (wymaga sudo)?" \
        || fail "bez Dockera nie da się uruchomić buildera"

    local distro
    distro=$(. /etc/os-release && echo "$ID")
    [ "$distro" = ubuntu ] || [ "$distro" = debian ] || distro=ubuntu
    sudo apt-get update
    sudo apt-get install -y ca-certificates curl gnupg
    sudo install -m 0755 -d /etc/apt/keyrings
    curl -fsSL "https://download.docker.com/linux/$distro/gpg" | sudo gpg --dearmor --yes -o /etc/apt/keyrings/docker.gpg
    sudo chmod a+r /etc/apt/keyrings/docker.gpg
    echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/$distro $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
        | sudo tee /etc/apt/sources.list.d/docker.list > /dev/null
    sudo apt-get update
    sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin

    sudo usermod -aG docker "$USER"
    echo
    echo "Docker zainstalowany. Żeby to konto mogło go używać, wyloguj się i zaloguj ponownie"
    echo "(albo uruchom ponownie komputer), a potem wpisz jeszcze raz: ./ggb.sh install"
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
        confirm "Czy połączenia na port 22 do GitHuba są blokowane?" \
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

# Kontrole przed instalacją: wszystko, co da się sprawdzić, zanim cokolwiek zostanie pobrane.
# $1 = liczba instalowanych wersji, $2 = 1, gdy z PlatformIO
preflight() {
    local versions=$1 platformio=$2 problems=() tool missing=() need free ram docker_root

    info "Sprawdzanie komputera"
    case "$(uname -m)" in
        x86_64|amd64) ok "procesor: $(uname -m)" ;;
        *) problems+=("procesor $(uname -m) — builder jest przygotowany dla komputerów x86-64 (zwykły PC, serwer)") ;;
    esac

    for tool in curl git openssl; do
        command -v "$tool" > /dev/null || missing+=("$tool")
    done
    if [ ${#missing[@]} -gt 0 ]; then
        if command -v apt-get > /dev/null && confirm "Brakuje programów: ${missing[*]}. Zainstalować (wymaga sudo)?"; then
            sudo apt-get update && sudo apt-get install -y "${missing[@]}"
        else
            problems+=("brakuje programów: ${missing[*]} — zainstaluj je i uruchom instalację ponownie")
        fi
    fi

    need=$((versions * DISK_PER_VERSION_GB + platformio * DISK_PLATFORMIO_GB))
    docker_root=$(docker info --format '{{.DockerRootDir}}' 2> /dev/null || true)
    for tool in "$HOME" "${docker_root:-/var/lib}"; do
        [ -d "$tool" ] || continue
        free=$(df -Pk "$tool" | awk 'NR==2 {print int($4 / 1048576)}')
        if [ "$free" -lt "$need" ]; then
            problems+=("za mało miejsca na dysku z katalogiem $tool: wolne ${free} GB, potrzeba około ${need} GB")
        else
            ok "dysk ($tool): wolne ${free} GB, potrzeba około ${need} GB"
        fi
    done

    ram=$(awk '/MemTotal/ {print int($2 / 1048576 + 0.5)}' /proc/meminfo)
    if [ "$ram" -lt "$RAM_MIN_GB" ]; then
        warn "pamięć: ${ram} GB — kompilacja ESP32 potrzebuje około ${RAM_MIN_GB} GB, może się nie udać"
    else
        ok "pamięć: ${ram} GB"
    fi

    if command -v curl > /dev/null; then
        curl -fsS -o /dev/null --max-time 15 https://github.com \
            && ok "połączenie z github.com działa" \
            || problems+=("brak połączenia z github.com — sprawdź internet (kod i rdzenie Arduino są pobierane z sieci)")
    fi

    if [ ${#problems[@]} -gt 0 ]; then
        echo
        echo "Instalacji nie da się zacząć:"
        printf '  - %s\n' "${problems[@]}"
        exit 1
    fi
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
}

# Domyślna gałąź repozytorium firmware; kod wyjścia 1, gdy repozytorium jest niedostępne (nie istnieje albo
# prywatne bez tokenu). Zapisane dane logowania gita są pomijane — kontener buildera ich nie ma.
# $1 = adres https, $2 = token (może być pusty)
remote_branch() {
    local url=$1 token=${2:-} askpass output
    askpass=$(mktemp)
    printf '#!/bin/sh\necho "$GGB_SOURCE_TOKEN"\n' > "$askpass"
    chmod 700 "$askpass"
    [ -z "$token" ] || url="https://x-access-token@${url#https://}"
    output=$(GIT_TERMINAL_PROMPT=0 GGB_SOURCE_TOKEN="$token" GIT_ASKPASS="$askpass" \
        git -c credential.helper= ls-remote --symref "$url" HEAD 2> /dev/null) || { rm -f "$askpass"; return 1; }
    rm -f "$askpass"
    echo "$output" | awk '$1 == "ref:" {sub("refs/heads/", "", $2); print $2; exit}'
}

# Wybór repozytorium firmware dla wersji $1. Ustawia SRC_REPO, SRC_BRANCH, SRC_TOKEN oraz FORK_REPO, FORK_BRANCH
# (puste, gdy drugie repozytorium z pary jest niedostępne).
choose_source() {
    local variant=$1 repos first second pick branch other
    # shellcheck disable=SC2207
    repos=($(variant_repos "$variant"))
    first=${repos[0]}; second=${repos[1]}
    SRC_TOKEN=''; FORK_REPO=''; FORK_BRANCH=''

    info "Źródła firmware — wersja $(variant_name "$variant")"
    echo "    Builder kompiluje firmware z repozytorium na GitHubie. Jeśli nie wiesz, co wybrać, zostaw [1]."
    while true; do
        pick=$(choose "Które repozytorium?" 1 "${first#https://github.com/} (oryginał)" "${second#https://github.com/} (fork)" "inne — podam adres")
        case "$pick" in
            1) SRC_REPO=$first; other=$second ;;
            2) SRC_REPO=$second; other=$first ;;
            *) SRC_REPO=$(ask "Adres repozytorium (https://github.com/właściciel/nazwa)" "$first"); other='' ;;
        esac
        SRC_REPO=${SRC_REPO%.git}; SRC_REPO=${SRC_REPO%/}
        if [[ ! "$SRC_REPO" =~ ^https://github\.com/[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]]; then
            echo "    Adres powinien wyglądać tak: https://github.com/właściciel/nazwa" >&2
            continue
        fi

        if branch=$(remote_branch "$SRC_REPO" "$SRC_TOKEN") && [ -n "$branch" ]; then
            break
        fi
        echo >&2
        echo "    Nie mam dostępu do $SRC_REPO." >&2
        echo "    Repozytorium nie istnieje albo jest prywatne — wtedy potrzebny jest token dostępu z GitHuba" >&2
        echo "    (Settings → Developer settings → Personal access tokens, uprawnienie do odczytu tego repozytorium)." >&2
        read -rs -p "    Token (Enter = wybiorę inne repozytorium): " SRC_TOKEN || true
        echo >&2
        if [ -n "$SRC_TOKEN" ]; then
            if branch=$(remote_branch "$SRC_REPO" "$SRC_TOKEN") && [ -n "$branch" ]; then
                break
            fi
            echo "    Z tym tokenem też nie ma dostępu." >&2
            SRC_TOKEN=''
        fi
    done
    ok "repozytorium: $SRC_REPO"
    SRC_BRANCH=$branch
    if [ "$ADVANCED" = 1 ]; then
        SRC_BRANCH=$(ask "Gałąź" "$branch")
    fi
    ok "gałąź: $SRC_BRANCH"

    # Drugie repozytorium z pary jako tryb /fork — tylko gdy da się je pobrać bez dodatkowych pytań
    if [ -n "$other" ] && branch=$(remote_branch "$other" "$SRC_TOKEN") && [ -n "$branch" ]; then
        FORK_REPO=$other; FORK_BRANCH=$branch
        ok "tryb /fork: $FORK_REPO ($FORK_BRANCH)"
    fi
}

# Hasło supervisora: dwa razy to samo, co najmniej PASSWORD_MIN znaków; Enter = wygenerowane.
# Ustawia ADMIN_PASSWORD i ADMIN_GENERATED.
ask_password() {
    local first second
    ADMIN_GENERATED=0
    while true; do
        read -rs -p "Hasło do panelu (co najmniej $PASSWORD_MIN znaków; Enter = wygeneruję): " first || true
        echo
        if [ -z "$first" ]; then
            ADMIN_PASSWORD=$(random_password)
            ADMIN_GENERATED=1
            ok "hasło zostanie wygenerowane i pokazane na końcu instalacji"
            return
        fi
        if [ ${#first} -lt "$PASSWORD_MIN" ]; then
            echo "    Hasło jest za krótkie (${#first} znaków)."
            continue
        fi
        read -rs -p "Powtórz hasło: " second || true
        echo
        [ "$first" = "$second" ] && { ADMIN_PASSWORD=$first; return; }
        echo "    Hasła się różnią — spróbuj jeszcze raz."
    done
}

# Pytania o jedną wersję (wszystkie przed długim pobieraniem). Wynik w zmiennych PLAN_<pole>_<wersja>.
plan_variant() {
    local variant=$1 target project ports port port2 db_port
    target=$(variant_dir "$variant")
    project=$(variant_project "$variant")
    # shellcheck disable=SC2207
    ports=($(variant_ports "$variant"))

    if [ "$ADVANCED" = 1 ]; then
        info "Ustawienia — wersja $(variant_name "$variant")"
        target=$(ask "Katalog instalacji" "$target")
        project=$(ask "Nazwa projektu Docker Compose" "$project")
    fi

    if [ -e "$target" ]; then
        if [ -f "$target/.ggb-install" ] && [ -f "$target/.env" ]; then
            ok "w $target jest przerwana instalacja — dokończę ją"
            eval "PLAN_resume_$variant=1"
            eval "PLAN_target_$variant=\$target"
            if ! step_done "$target" zrodla; then
                choose_source "$variant"
                eval "PLAN_repo_$variant=\$SRC_REPO"
                eval "PLAN_branch_$variant=\$SRC_BRANCH"
                eval "PLAN_token_$variant=\$SRC_TOKEN"
                eval "PLAN_forkrepo_$variant=\$FORK_REPO"
                eval "PLAN_forkbranch_$variant=\$FORK_BRANCH"
            fi
            return
        fi
        fail "katalog $target już istnieje.
       Jeśli to działająca instalacja: cd $target && ./ggb.sh status
       Jeśli chcesz zainstalować od nowa: cd $target && ./ggb.sh uninstall, potem usuń katalog."
    fi
    docker ps -a --format '{{.Names}}' 2> /dev/null | grep -q "^${project}_" \
        && fail "istnieją już kontenery projektu „$project” — to inna instalacja buildera. Uruchom z --advanced i podaj inną nazwę projektu."

    port=$(free_port "${ports[0]}"); USED_PORTS="$USED_PORTS$port "
    port2=$(free_port "${ports[1]}"); USED_PORTS="$USED_PORTS$port2 "
    db_port=$(free_port "${ports[2]}"); USED_PORTS="$USED_PORTS$db_port "
    [ "$port" = "${ports[0]}" ] || ok "port ${ports[0]} jest zajęty — strona będzie na porcie $port"
    if [ "$ADVANCED" = 1 ]; then
        port=$(ask "Port strony" "$port")
        port2=$(ask "Port dodatkowy" "$port2")
        db_port=$(ask "Port bazy danych" "$db_port")
        USED_PORTS="$USED_PORTS$port $port2 $db_port "
    fi

    choose_source "$variant"
    eval "PLAN_resume_$variant=0"
    eval "PLAN_target_$variant=\$target"
    eval "PLAN_project_$variant=\$project"
    eval "PLAN_port_$variant=\$port"
    eval "PLAN_port2_$variant=\$port2"
    eval "PLAN_dbport_$variant=\$db_port"
    eval "PLAN_repo_$variant=\$SRC_REPO"
    eval "PLAN_branch_$variant=\$SRC_BRANCH"
    eval "PLAN_token_$variant=\$SRC_TOKEN"
    eval "PLAN_forkrepo_$variant=\$FORK_REPO"
    eval "PLAN_forkbranch_$variant=\$FORK_BRANCH"
}

plan_value() { eval "echo \"\${PLAN_$1_$2:-}\""; }

# Polecenie konsoli Symfony w kontenerze; $1 = kontener
console_in() {
    local container=$1; shift
    docker exec "$container" php bin/console "$@"
}

# Instalacja jednej wersji według planu; każdy ukończony krok jest zapisywany
install_variant() {
    local variant=$1 target project port branch web scheduler waited=0
    target=$(plan_value target "$variant")
    # Gałąź rozwojową instaluje się zmiennymi GGB_BRANCH_OLD i GGB_BRANCH_NEW (np. do sprawdzenia zmian przed wydaniem)
    branch=$(variant_branch "$variant")
    if [ "$variant" = new ]; then branch=${GGB_BRANCH_NEW:-$branch}; else branch=${GGB_BRANCH_OLD:-$branch}; fi

    info "Instalacja — wersja $(variant_name "$variant")"
    if ! step_done "$target" kod; then
        ok "pobieranie kodu (gałąź $branch)"
        git clone --quiet --branch "$branch" "${GGB_REPO:-$REPO_DEFAULT}" "$target" \
            || fail "nie udało się pobrać kodu buildera — sprawdź internet i uruchom instalację ponownie"
        # Znacznik postępu nie jest częścią kodu — aktualizacja wymaga czystego katalogu
        echo "/.ggb-install" >> "$target/.git/info/exclude"
        step_mark "$target" kod
    fi

    if ! step_done "$target" konfiguracja; then
        mkdir -p "$BACKUP_ROOT" "$target/app_data/guide"
        generate_env "$target" "$branch" "$(plan_value project "$variant")" "$(plan_value port "$variant")" \
            "$(plan_value port2 "$variant")" "$(plan_value dbport "$variant")" "$BACKUP_ROOT"
        check_env "$target" || fail "konfiguracja w $target/.env jest niekompletna — popraw ją i uruchom instalację ponownie"
        step_mark "$target" konfiguracja
    fi

    # Dalsze kroki czytają projekt i port z .env — tak samo przy dokańczaniu przerwanej instalacji
    DIR=$target
    project=$(env_value COMPOSE_PROJECT_NAME)
    port=$(env_value BUILDER_PORT)
    web="${project}_web"; scheduler="${project}_scheduler"

    if ! step_done "$target" obrazy; then
        info "Budowanie obrazów — to najdłuższy krok, kilkanaście minut (pobierane są rdzenie Arduino)"
        (cd "$target" && docker compose build) \
            || fail "budowanie obrazów nie powiodło się — najczęściej to przerwa w połączeniu. Uruchom instalację ponownie, dokończy od tego miejsca."
        step_mark "$target" obrazy
    fi

    info "Uruchamianie usług"
    slots_dir
    # Po przerwanej instalacji Docker potrafi jeszcze przez kilka minut kończyć tworzenie kontenera kompilatora
    # (kopiuje rdzenie Arduino na wolumen) i zgłasza wtedy zajętą nazwę — kolejne próby co 20 s
    local attempt=0
    until (cd "$target" && docker compose up -d); do
        attempt=$((attempt + 1))
        [ "$attempt" -lt 15 ] || fail "usługi nie wystartowały — sprawdź: cd $target && docker compose logs"
        ok "Docker jeszcze nie jest gotowy — ponawiam za 20 s (próba $attempt z 15)"
        sleep 20
    done

    if ! step_done "$target" baza; then
        ok "czekam na bazę danych"
        until docker exec "${project}_db" sh -c 'A=$(command -v mariadb-admin || command -v mysqladmin); "$A" ping -h 127.0.0.1 --protocol=tcp -uroot -p"$MYSQL_ROOT_PASSWORD" --silent' > /dev/null 2>&1; do
            sleep 3; waited=$((waited + 3))
            [ "$waited" -gt 180 ] && fail "baza danych nie wstała w 3 minuty — sprawdź: cd $target && docker compose logs db"
        done
        # Kontener web po starcie instaluje biblioteki PHP — konsola działa dopiero po tym
        waited=0
        until docker exec "$web" php bin/console about > /dev/null 2>&1; do
            sleep 5; waited=$((waited + 5))
            [ "$waited" -gt 300 ] && fail "aplikacja nie wystartowała w 5 minut — sprawdź: cd $target && docker compose logs web"
        done
        console_in "$web" doctrine:migrations:migrate --no-interaction --allow-no-migration > /dev/null \
            || fail "nie udało się przygotować bazy danych — sprawdź: cd $target && docker compose logs web"
        ok "baza danych gotowa"
        step_mark "$target" baza
    fi

    if ! step_done "$target" zrodla; then
        info "Źródła firmware"
        console_in "$web" app:settings:set github.repository "$(plan_value repo "$variant")" > /dev/null
        console_in "$web" app:settings:set github.branch "$(plan_value branch "$variant")" > /dev/null
        if [ -n "$(plan_value token "$variant")" ]; then
            printf '%s' "$(plan_value token "$variant")" | docker exec -i "$web" php bin/console app:settings:set github.token --stdin > /dev/null
        fi
        if [ -n "$(plan_value forkrepo "$variant")" ]; then
            console_in "$web" app:settings:set github.fork_repository "$(plan_value forkrepo "$variant")" > /dev/null
            console_in "$web" app:settings:set github.fork_branch "$(plan_value forkbranch "$variant")" > /dev/null
            if [ -n "$(plan_value token "$variant")" ]; then
                printf '%s' "$(plan_value token "$variant")" | docker exec -i "$web" php bin/console app:settings:set github.fork_token --stdin > /dev/null
            fi
        fi
        if [ "$variant" = new ] && [ "$WITH_PLATFORMIO" = 1 ]; then
            for mode in main test fork fork_test; do
                console_in "$web" app:settings:set "compile.platformio_$mode" 1 > /dev/null
            done
            ok "PlatformIO włączone — pakiety pobiorą się w tle w ciągu kilkunastu minut"
        fi
        # Bez źródeł strona nie ruszy (wersje i opcje buildera czytane są z repozytorium)
        if console_in "$scheduler" app:sources:sync --actor=instalacja; then
            step_mark "$target" zrodla
        else
            warn "nie udało się pobrać źródeł firmware — po instalacji sprawdź ustawienia w panelu (GitHub) i uruchom: ./ggb.sh console app:sources:sync"
        fi
    fi

    if ! step_done "$target" listy; then
        # W świeżej instalacji list rdzeni i płytek jeszcze nie ma; potem odnawia je harmonogram.
        # Wymagają dostępu do Dockera, więc uruchamiane w kontenerze scheduler.
        ok "listy rdzeni i płytek Arduino"
        console_in "$scheduler" app:arduino:cores > /dev/null \
            || warn "nie udało się zapisać listy rdzeni — uruchom później: ./ggb.sh console app:arduino:cores"
        console_in "$scheduler" app:arduino:boards > /dev/null \
            || warn "nie udało się zapisać listy płytek — uruchom później: ./ggb.sh console app:arduino:boards"
        step_mark "$target" listy
    fi

    if ! step_done "$target" konto; then
        printf '%s' "$ADMIN_PASSWORD" | docker exec -i "$web" php bin/console app:admin:create "$ADMIN_LOGIN" "Supervisor" --stdin > /dev/null \
            || fail "nie udało się założyć konta panelu — uruchom: cd $target && ./ggb.sh console app:admin:create $ADMIN_LOGIN"
        console_in "$web" app:admin:supervisor "$ADMIN_LOGIN" > /dev/null || true
        ok "konto panelu: $ADMIN_LOGIN"
        step_mark "$target" konto
    fi

    local code
    code=$(http_code "http://localhost:$port/")
    [ "$code" = 200 ] && ok "strona odpowiada (HTTP 200)" || warn "strona odpowiada kodem $code — sprawdź: cd $target && ./ggb.sh status"
    # Instalacja skończona — znacznik postępu niepotrzebny
    rm -f "$target/.ggb-install"
    SUMMARY+=("$(variant_name "$variant")|$target|$port")
}

cmd_install() {
    info "Instalacja GUI-Generic Builder"
    [ "$(id -u)" -ne 0 ] || fail "nie uruchamiaj instalacji jako root — użyj zwykłego konta z prawem do sudo"

    # Jedna instalacja naraz: dwie uruchomione równolegle tworzyłyby te same kontenery i bazę
    if command -v flock > /dev/null; then
        exec 9> "${TMPDIR:-/tmp}/ggb-install-$(id -u).lock"
        flock -n 9 || fail "instalacja już trwa (w innym oknie albo w tle) — poczekaj, aż się skończy"
    fi

    local pick variants variant resume=0
    echo "    Builder to strona, na której wybiera się płytkę i funkcje, a w zamian dostaje gotowy firmware."
    echo "    Są dwie wersje — mogą działać obok siebie:"
    pick=$(choose "Którą wersję zainstalować?" 2 \
        "stara — firmware GUI-Generic (publiczne źródła, już nierozwijane)" \
        "nowa — firmware GUI-Generic NX, następca starego" \
        "obie")
    case "$pick" in
        1) variants="old" ;;
        2) variants="new" ;;
        *) variants="old new" ;;
    esac

    WITH_PLATFORMIO=0
    if [[ "$variants" == *new* ]] && [ "$ADVANCED" = 1 ]; then
        confirm "Włączyć w nowej wersji drugi kompilator, PlatformIO (dodatkowe około ${DISK_PLATFORMIO_GB} GB)?" && WITH_PLATFORMIO=1
    fi

    # shellcheck disable=SC2086
    preflight "$(set -- $variants; echo $#)" "$WITH_PLATFORMIO"
    install_docker

    # Klucz wdrożeniowy tylko dla repozytorium prywatnego podanego w GGB_REPO jako adres SSH (git@github-ggb:…)
    if [[ "${GGB_REPO:-}" == git@* ]]; then
        install_key
    fi

    BACKUP_ROOT="$HOME/ggb-backup"
    if [ "$ADVANCED" = 1 ]; then
        BACKUP_ROOT=$(ask "Katalog kopii zapasowych" "$BACKUP_ROOT")
    fi

    for variant in $variants; do
        plan_variant "$variant"
        [ "$(plan_value resume "$variant")" = 1 ] && resume=1
    done

    info "Konto do panelu administracyjnego"
    while true; do
        ADMIN_LOGIN=$(ask "Login" admin)
        [[ "$ADMIN_LOGIN" =~ ^[A-Za-z0-9._-]{3,50}$ ]] && break
        echo "    Login: od 3 do 50 znaków — litery, cyfry, kropka, podkreślenie, myślnik."
    done
    ask_password

    info "Zaczynam — od teraz nie trzeba niczego wpisywać"
    [ "$resume" = 0 ] || ok "dokańczam przerwaną instalację"
    SUMMARY=()
    for variant in $variants; do
        install_variant "$variant"
    done

    info "Gotowe"
    local entry name target port
    for entry in "${SUMMARY[@]}"; do
        IFS='|' read -r name target port <<< "$entry"
        echo
        echo "  Wersja $name"
        echo "    strona:   http://localhost:$port/"
        echo "    panel:    http://localhost:$port/set-panel"
        echo "    katalog:  $target"
    done
    echo
    echo "  Login do panelu: $ADMIN_LOGIN"
    [ "$ADMIN_GENERATED" = 0 ] || echo "  Hasło do panelu: $ADMIN_PASSWORD   (zapisz je — nie da się go potem odczytać)"
    echo "  Kopie zapasowe:  $BACKUP_ROOT"
    echo "  Hasła bazy i klucz szyfrowania są w pliku .env w katalogu instalacji — zrób jego kopię."
    echo
    echo "  Na co dzień (w katalogu instalacji):"
    echo "    ./ggb.sh status      co działa i pod jakim adresem"
    echo "    ./ggb.sh upgrade     aktualizacja buildera"
    echo "    ./ggb.sh stop        zatrzymanie,  ./ggb.sh start — uruchomienie"
    echo "    ./ggb.sh uninstall   usunięcie instalacji"
    echo
    echo "  Poczta z powiadomieniami i reCAPTCHA są wyłączone; ustawia się je w panelu."
}

cmd_uninstall() {
    require_project
    local answer
    info "Usunięcie instalacji: $DIR (projekt $PROJECT)"
    echo "    Zostaną usunięte kontenery, baza danych z zamówieniami i ustawieniami oraz obrazy tego projektu."
    echo "    Zostają: katalog $DIR (kod, .env, skompilowane firmware) i kopie zapasowe w $(backup_dir)."
    read -r -p "    Żeby potwierdzić, wpisz nazwę projektu ($PROJECT): " answer || true
    [ "$answer" = "$PROJECT" ] || fail "nazwa się nie zgadza — nic nie usunięto"

    compose down --volumes --rmi local --remove-orphans
    info "Usunięto"
    ok "katalog można teraz usunąć: rm -rf $DIR   (kontenery tworzyły w nim pliki jako root — może być potrzebne sudo)"
}

# --- Pomoc i wybór polecenia -------------------------------------------------

cmd_help() {
    cat <<'POMOC'
GUI-Generic Builder — zarządzanie instalacją

Użycie: ./ggb.sh <polecenie> [argumenty] [--force]

  install [--advanced]    instalacja od zera: starej wersji, nowej albo obu (pyta o wersję, źródła firmware
                          i hasło do panelu; --advanced — także o katalog, porty i PlatformIO)
  uninstall               usunięcie kontenerów, bazy i obrazów tej instalacji (katalog i kopie zostają)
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
    ADVANCED=0
    for arg in "$@"; do
        case "$arg" in
            --force) force=0 ;;
            --advanced) ADVANCED=1 ;;
            *) args+=("$arg") ;;
        esac
    done

    case "$command" in
        install)          cmd_install ;;
        uninstall)        cmd_uninstall ;;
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
