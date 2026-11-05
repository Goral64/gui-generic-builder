#!/usr/bin/env bash
# Strażnik usług kompilacji: restart arduino-cli, platformio, automation i scheduler na zlecenie z panelu
# („Restartuj usługi kompilacji” na stronie Stan) albo sam, gdy scheduler przestaje odpowiadać.
#
# Panel nie ma dostępu do Dockera, a gdy usługi stoją, scheduler zwykle też, więc zlecenie zapisuje sam panel
# w app_data/runtime. Skrypt uruchamia deploy/auto-update.sh co minutę (ten sam wpis w crontabie), pod jego
# blokadą — nie działa w trakcie aktualizacji z panelu. Można go też uruchomić ręcznie w katalogu projektu.
#
# Restart automatyczny: scheduler działa od ponad 15 min, a jego znacznik (runtime/compile.env, zapisywany co minutę)
# jest starszy niż 15 min. Najwyżej raz na godzinę. Zatrzymany scheduler (np. ręcznie albo przez deploy.sh) nie jest
# restartowany. Wynik zapisuje w runtime/restart.result, odbiera go scheduler po starcie (dziennik i poczta).
set -uo pipefail

export PATH="$PATH:/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/snap/bin"

RUNTIME=app_data/runtime
REQUEST=$RUNTIME/restart.request
RESULT=$RUNTIME/restart.result
LOG=$RUNTIME/restart.log
TICK=$RUNTIME/compile.env
SERVICES="arduino-cli platformio automation scheduler"
STALE_SECONDS=900
AUTO_INTERVAL=3600

value() {
    sed -n "s/^$2=//p" "$1" 2>/dev/null | head -n 1
}

env_value() {
    grep -E "^$1=" .env | tail -n 1 | cut -d= -f2- | sed -E 's/^["'\'']|["'\'']$//g'
}

write_result() {
    local ok=$1 message=$2
    printf 'id=%s\nactor=%s\nok=%s\nreason=%s\nstarted=%s\nfinished=%s\nmessage=%s\n' \
        "$ID" "$ACTOR" "$ok" "$REASON" "$STARTED" "$(date +%s)" "$message" > "$RESULT.tmp"
    chmod 666 "$RESULT.tmp"
    mv -f "$RESULT.tmp" "$RESULT"
}

restart() {
    echo "Restart usług: $SERVICES ($(date '+%F %T'))"
    echo "Zlecił: $ACTOR, powód: $REASON"
    echo
    echo "== Procesy w kontenerach przed restartem"
    docker stats --no-stream --format '{{.Name}} {{.PIDs}}' 2>&1 | grep "^${PROJECT}_" || true
    echo
    echo "== docker compose restart"
    # shellcheck disable=SC2086
    timeout 600 docker compose restart $SERVICES
}

main() {
    cd "$(dirname "$0")/.." || exit 1
    [ -d "$RUNTIME" ] && [ -f .env ] || exit 0

    PROJECT=$(env_value COMPOSE_PROJECT_NAME)
    local state now last started_at age
    state=${XDG_STATE_HOME:-$HOME/.local/state}/ggb-auto-update
    mkdir -p "$state"
    state="$state/$(pwd | tr / _)"
    now=$(date +%s)

    ID="" ACTOR="" REASON=""
    if [ -f "$REQUEST" ]; then
        ID=$(value "$REQUEST" id)
        last=$(cat "$state.restart.last" 2>/dev/null || true)
        if [ -n "$ID" ] && [ "$ID" != "$last" ]; then
            ACTOR=$(value "$REQUEST" actor)
            REASON="zlecenie z panelu"
            echo "$ID" > "$state.restart.last"
        else
            ID=""
        fi
    fi

    if [ -z "$REASON" ] && [ -f "$TICK" ]; then
        # Scheduler musi działać od dłuższego czasu — świeży start (wdrożenie, restart) jeszcze nie zapisał znacznika
        started_at=$(docker inspect -f '{{if .State.Running}}{{.State.StartedAt}}{{end}}' "${PROJECT}_scheduler" 2>/dev/null) || exit 0
        [ -n "$started_at" ] || exit 0
        [ $(( now - $(date -d "$started_at" +%s) )) -ge $STALE_SECONDS ] || exit 0
        age=$(( now - $(stat -c %Y "$TICK") ))
        [ "$age" -ge $STALE_SECONDS ] || exit 0
        last=$(cat "$state.restart.auto" 2>/dev/null || echo 0)
        [ $(( now - last )) -ge $AUTO_INTERVAL ] || exit 0
        echo "$now" > "$state.restart.auto"
        ACTOR="strażnik"
        REASON="scheduler nie odpowiada od $(( age / 60 )) min"
    fi

    [ -n "$REASON" ] || exit 0

    STARTED=$now
    : > "$LOG"
    chmod 666 "$LOG" 2>/dev/null || true
    if restart > "$LOG" 2>&1; then
        write_result 1 "usługi zrestartowane"
    else
        write_result 0 "restart nie powiódł się"
    fi
    chmod 666 "$LOG" 2>/dev/null || true
}

main "$@"; exit
