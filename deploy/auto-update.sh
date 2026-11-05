#!/usr/bin/env bash
# Aktualizacja buildera na zlecenie z panelu (zadanie harmonogramu „Aktualizacja buildera”, builder_update).
# Przy okazji co minutę strażnik usług kompilacji (deploy/watchdog.sh).
#
# Scheduler w kontenerze nie może wdrożyć nowej wersji sam: deploy.sh go zatrzymuje, a klucz do GitHuba jest
# na hoście. Zostawia więc zlecenie w app_data/runtime, a ten skrypt, uruchamiany co minutę z crona
# użytkownika, który zwykle wdraża, wykonuje je: deploy.sh --dry-run, kopia bazy, deploy.sh, wynik dla panelu.
#
# Wpis w crontabie (crontab -e), ścieżka do katalogu projektu:
#   * * * * * /home/<użytkownik>/<katalog projektu>/deploy/auto-update.sh > /dev/null 2>&1
#
# Wdrażana jest zawsze gałąź, na której stoi katalog na serwerze (jak przy ręcznym deploy.sh).
# Zmiany wymagające ręcznej przebudowy usług (db, arduino-cli, platformio) — tylko ręcznie, skrypt odmawia.
set -uo pipefail

# Cron daje krótki PATH (zwykle /usr/bin:/bin) — docker bywa w /usr/local/bin albo /snap/bin
export PATH="$PATH:/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/snap/bin"

RUNTIME=app_data/runtime
REQUEST=$RUNTIME/auto-update.request
RUNNER=$RUNTIME/auto-update.runner
RESULT=$RUNTIME/auto-update.result
LOG=$RUNTIME/auto-update.log
STATE=$RUNTIME/auto-update.state

request_value() {
    sed -n "s/^$1=//p" "$REQUEST" | head -n 1
}

# Wynik zapisywany w całości naraz — scheduler może go czytać w dowolnej chwili
write_result() {
    local ok=$1 message=$2
    printf 'id=%s\nactor=%s\nok=%s\nstarted=%s\nfinished=%s\nmessage=%s\n' \
        "$ID" "$ACTOR" "$ok" "$STARTED" "$(date +%s)" "$message" > "$RESULT.tmp"
    chmod 666 "$RESULT.tmp"
    mv -f "$RESULT.tmp" "$RESULT"
}

# Stan wykonania dla panelu (zlecenie, start, koniec) — na czas wdrożenia scheduler jest zatrzymany, panel czyta plik sam
write_state() {
    printf 'id=%s\nstarted=%s\nfinished=%s\n' "$ID" "$STARTED" "$1" > "$STATE.tmp"
    chmod 666 "$STATE.tmp"
    mv -f "$STATE.tmp" "$STATE"
}

update() {
    local dry rc
    echo "Zlecenie $ID od: $ACTOR ($(date '+%F %T'))"
    echo "Katalog: $(pwd), gałąź: $(git branch --show-current), przed: $(git rev-parse --short HEAD)"

    echo
    echo "== Sprawdzenie (deploy.sh --dry-run)"
    dry=$(./deploy/deploy.sh --dry-run 2>&1)
    rc=$?
    echo "$dry"
    if [ $rc -ne 0 ]; then
        RESULT_MESSAGE="sprawdzenie zmian nie powiodło się"
        return 1
    fi
    if grep -q '^Brak nowych commitów' <<< "$dry"; then
        RESULT_MESSAGE="brak nowych commitów, wersja bez zmian ($(git rev-parse --short HEAD))"
        return 0
    fi
    if grep -q 'przebuduj je ręcznie' <<< "$dry"; then
        RESULT_MESSAGE="zmiany wymagają ręcznej przebudowy usług — aktualizacja wstrzymana"
        return 1
    fi

    echo
    echo "== Kopia zapasowa"
    if ! ./ggb.sh backup; then
        RESULT_MESSAGE="kopia zapasowa nie powiodła się — aktualizacja wstrzymana"
        return 1
    fi

    echo
    echo "== Wdrożenie (deploy.sh)"
    if ! ./deploy/deploy.sh; then
        RESULT_MESSAGE="wdrożenie nie powiodło się (wersja $(git rev-parse --short HEAD))"
        return 1
    fi
    RESULT_MESSAGE="wdrożono $(git rev-parse --short HEAD), builder $(sed -nE "s/^[[:space:]]*builder\.version:[[:space:]]*'?([^' ]+)'?.*/\1/p" web/app/config/builder_version.yaml)"
}

# Cała logika w funkcji: deploy.sh aktualizuje przez git także ten plik, a bash czyta skrypt w trakcie działania
main() {
    cd "$(dirname "$0")/.." || exit 1
    [ -d "$RUNTIME" ] || exit 0

    # Znacznik życia przed blokadą — trwające wdrożenie nie może wyglądać jak niedziałający skrypt
    printf 'time=%s\ncommit=%s\n' "$(date +%s)" "$(git rev-parse --short HEAD 2>/dev/null)" > "$RUNNER.tmp" \
        && chmod 666 "$RUNNER.tmp" && mv -f "$RUNNER.tmp" "$RUNNER"

    local state lock last
    state=${XDG_STATE_HOME:-$HOME/.local/state}/ggb-auto-update
    mkdir -p "$state"
    lock="$state/$(pwd | tr / _)"
    exec 9> "$lock.lock"
    flock -n 9 || exit 0

    # Strażnik usług kompilacji (restart z panelu albo przy niedziałającym schedulerze) — pod tą samą blokadą,
    # więc nie w trakcie aktualizacji
    [ -x deploy/watchdog.sh ] && timeout 900 deploy/watchdog.sh > /dev/null 2>&1

    [ -f "$REQUEST" ] || exit 0
    ID=$(request_value id)
    ACTOR=$(request_value actor)
    [ -n "$ID" ] || exit 0
    last=$(cat "$lock.last" 2>/dev/null || true)
    [ "$ID" = "$last" ] && exit 0
    # Zapisane przed wdrożeniem — zlecenie wykonuje się raz, także gdy wdrożenie przerwie ten skrypt
    echo "$ID" > "$lock.last"

    STARTED=$(date +%s)
    RESULT_MESSAGE=""
    : > "$LOG"
    chmod 666 "$LOG" 2>/dev/null || true
    write_state ""
    if update > "$LOG" 2>&1; then
        write_result 1 "$RESULT_MESSAGE"
    else
        write_result 0 "${RESULT_MESSAGE:-nieznany błąd}"
    fi
    write_state "$(date +%s)"
    chmod 666 "$LOG" 2>/dev/null || true
}

# Jedna linia: po powrocie z main bash nie doczytuje już pliku, który mógł się zmienić
main "$@"; exit
