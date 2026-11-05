#!/bin/bash
if [ ! ${1} ]; then
        SLEEP=0
else
        SLEEP=${1}
fi

if [ -z "${DATA_DIR}" ]; then
  DATA_DIR=/app_data
fi

# Limit równoległych kompilacji z ustawienia compile.max_parallel (plik zapisuje scheduler co minutę)
MAX_PARALLEL=5
# Górny limit czasu jednej kompilacji (s) — po nim proces w kontenerze kompilacji jest zabijany, a zadanie kończy się
# błędem. Zawieszona kompilacja nie zajmuje miejsca w limicie równoległych bez końca
COMPILE_TIMEOUT=3600
# Limit czasu poleceń pomocniczych (docker exec … ps, php bin/console) — zawieszony Docker albo PHP nie może
# zostawiać procesów tego skryptu, który cron uruchamia 6 razy na minutę
EXEC_TIMEOUT=120
if [ -f "${DATA_DIR}/runtime/compile.env" ]; then
  . "${DATA_DIR}/runtime/compile.env"
fi

sleep ${SLEEP}

SLEEP="`date +'%H:%M'`:${SLEEP}"

# Skrypt aktualizacji źródeł trybu i katalog jego repozytorium
GITPULLS="guiVer:gg guiVerTest:gg-test guiVerFork:gg-fork guiVerTestFork:gg-fork-test"

for ENTRY in ${GITPULLS}
do
	GITPULL=${ENTRY%%:*}
	NVER=${DATA_DIR}/${GITPULL}.sh
	# Przejęcie skryptu zmianą nazwy (atomowa) — skrypt kolejki rusza co 10 s i przy wolnym pobieraniu kolejne
	# uruchomienie wykonywało tę samą aktualizację drugi raz; .sh.pull oznacza też dla strony „aktualizacja trwa”
	if [ -f "${NVER}" ] && mv "${NVER}" "${NVER}.pull" 2>/dev/null; then
        echo "(${SLEEP}) START GIT PULL ${GITPULL} `date '+%Y-%m-%d %H:%M:%S'`"
        echo "(${SLEEP}) Informacja o nowej wersji GUI, uruchamiam git pull ..."
        # Ta sama blokada co aktualizacja źródeł testowych przed kompilacją
        UPDATE_OUT=$(flock -w 120 "${DATA_DIR}/github/${ENTRY#*:}/.git/ggb-update.lock" "${NVER}.pull" 2>&1)
        UPDATE_RC=$?
        echo "${UPDATE_OUT}"
        rm -f "${NVER}.pull"
        # Wynik aktualizacji trafia do historii (panel); przy błędzie idzie powiadomienie na mail.admin
        printf '%s' "${UPDATE_OUT}" | timeout ${EXEC_TIMEOUT} docker exec -i "${DOCKER_PREFIX}_web" \
            php bin/console app:gui:update-recorded "${GITPULL}" --exit-code=${UPDATE_RC} > /dev/null 2>&1 \
            || echo "(${SLEEP}) UWAGA: nie zapisano wyniku aktualizacji ${GITPULL}"
        echo "(${SLEEP}) END GIT PULL ${GITPULL} `date '+%Y-%m-%d %H:%M:%S'`"
	fi
done

# Zadania przerwane w trakcie (restart kontenera, brak miejsca na dysku): .sh.run bez procesu w arduino_cli zajmowało
# miejsce w limicie równoległych kompilacji i kolejka stawała. Obsługa: app:build:interrupted (ponowienie albo porzucenie).
# Pod blokadą (skrypt rusza kilka razy na minutę); tylko zadania przejęte ponad 5 min temu — ctime zmienia mv przy
# przejęciu (mtime zostaje z zamówienia), a tryby testowe przed kompilacją aktualizują źródła (blokada + fetch do 240 s).
(
    flock -n 8 || exit 0
    for RUN in ${DATA_DIR}/*bv*.sh.run; do
        [ -f "${RUN}" ] || continue
        [ $(( $(date +%s) - $(stat -c %Z "${RUN}") )) -ge 300 ] || continue
        # Kontener kompilacji ze skryptu (PlatformIO albo arduino-cli). Brak do niego dostępu — nie wiadomo,
        # czy proces żyje, więc nic nie ruszamy
        CONTAINER="${DOCKER_PREFIX}_arduino_cli"
        sed -n 2p "${RUN}" | grep -qx '# Silnik: platformio' && CONTAINER="${DOCKER_PREFIX}_platformio"
        PROC=$(timeout ${EXEC_TIMEOUT} docker exec "${CONTAINER}" ps -eo args 2>/dev/null) || continue
        JOB=$(basename "${RUN}")
        if ! printf '%s\n' "${PROC}" | grep -qF "${JOB}"; then
            echo "(${SLEEP}) Przerwane zadanie bez procesu kompilacji: ${JOB}"
            timeout ${EXEC_TIMEOUT} docker exec "${DOCKER_PREFIX}_web" php bin/console app:build:interrupted "${JOB}" \
                || echo "(${SLEEP}) UWAGA: nie obsłużono przerwanego zadania ${JOB}"
        fi
    done
) 8>"${DATA_DIR}/runtime/interrupted.lock"

PRUN=`ls -1 ${DATA_DIR}/*bv*.sh.run 2>/dev/null | grep -c 'sh.run'`
PWAIT=`ls -1 ${DATA_DIR}/*bv*.sh 2>/dev/null | grep -c 'sh'`
POL=`ls -1 ${DATA_DIR}/*bv*.sh 2>/dev/null | head -1`
TESTWAIT=`ls -1 ${DATA_DIR}/*bv*.sh.test 2>/dev/null | grep -c 'sh.test'`

if [ ${PRUN} -ge ${MAX_PARALLEL} ]; then
        echo "(${SLEEP}) START `date '+%Y-%m-%d %H:%M:%S'`"
        echo "(${SLEEP}) Wykonuje się ${PRUN} proces(ów), oczekuje ${PWAIT}, testowych ${TESTWAIT}"
        if [ ${PWAIT} -ne 0 ]; then
                echo "(${SLEEP}) Następny w kolejce ${POL}"
        fi
        echo "(${SLEEP}) KONIEC `date '+%Y-%m-%d %H:%M:%S'`"
        exit 0
else
        if [ ${PWAIT} -eq 0 ]; then
                if [ ${TESTWAIT} -ne 0 ]; then
                        echo "(${SLEEP}) START `date '+%Y-%m-%d %H:%M:%S'`"
                        TEST=`ls -1 ${DATA_DIR}/*.sh.test 2>/dev/null | head -1`
                        rename 's/\.test//' ${TEST}
                        echo "(${SLEEP}) Testowy następny w kolejce ${TEST}"
                        echo "(${SLEEP}) KONIEC `date '+%Y-%m-%d %H:%M:%S'`"
                fi
        fi
fi

# Wspólny limit kompilacji na serwerze (compile.max_total): miejsce to blokada pliku slot.N w katalogu współdzielonym
# z innymi builderami, trzymana do końca tego skryptu (także przez docker exec kompilacji). Blokada znika razem
# z procesem, więc zabita kompilacja nie zostawia zajętego miejsca. Bez katalogu albo MAX_TOTAL — bez limitu wspólnego.
SLOTS_DIR=/compile-slots
if [ ${POL} ] && [ -d "${SLOTS_DIR}" ] && [ "${MAX_TOTAL:-0}" -gt 0 ]; then
    SLOT=""
    OPENED=0
    for N in $(seq 1 ${MAX_TOTAL}); do
        { exec {SLOT_FD}>>"${SLOTS_DIR}/slot.${N}"; } 2>/dev/null || continue
        OPENED=$((OPENED + 1))
        # Odświeżenie czasu pliku — porządki katalogów tymczasowych nie usuwają używanych plików
        touch "${SLOTS_DIR}/slot.${N}"
        if flock -n ${SLOT_FD}; then
            SLOT=${N}
            break
        fi
        exec {SLOT_FD}>&-
    done
    # Katalog bez możliwości zapisu (np. usunięty na hoście po starcie kontenera) — kolejka nie może przez to stanąć
    if [ ${OPENED} -eq 0 ]; then
        echo "(${SLEEP}) UWAGA: katalog ${SLOTS_DIR} niedostępny — kompilacja bez wspólnego limitu"
    elif [ -z "${SLOT}" ]; then
        echo "(${SLEEP}) Wspólny limit kompilacji na serwerze (${MAX_TOTAL}) zajęty, oczekuje ${PWAIT}"
        exit 0
    fi
fi

if [ ${POL} ]; then
    ZADANIE=`ls -la --full-time ${POL} | cut -f1 -d'.' | cut -f6,7 -d' '`
    # Przejęcie zadania od razu (zmiana nazwy jest atomowa) — skrypt rusza co 10 s, a bez tego kolejne uruchomienie
    # mogło wziąć to samo zadanie przed zmianą nazwy w skrypcie kompilacji i uruchomić je drugi raz
    if ! mv "${POL}" "${POL}.run" 2>/dev/null; then
        echo "(${SLEEP}) Zadanie ${POL} przejęte przez inne uruchomienie"
        exit 0
    fi
		echo "(${SLEEP}) ZADANIE WYGENEROWANO ${ZADANIE}"
    STARTCOMP=`date '+%Y-%m-%d %H:%M:%S'`
    echo "(${SLEEP}) START COMPILE ${STARTCOMP}"
    # Historia kompilacji: wpis otwierany przed startem, zamykany przez app:build:set-status
    HASH_START=$(basename "${POL}" .sh | rev | cut -d'_' -f1 | rev)
    timeout ${EXEC_TIMEOUT} docker exec "${DOCKER_PREFIX}_web" php bin/console app:build:started "${HASH_START}" --file="${POL}.run" > /dev/null 2>&1 \
        || echo "(${SLEEP}) UWAGA: nie zapisano rozpoczęcia kompilacji ${HASH_START}"
    # Tryby testowe (/test, /fork-test) kompilują HEAD gałęzi z chwili zamówienia — pobranie przed kompilacją
    # sprowadza ten commit i odświeża źródła lokalne (formularz); blokada, żeby równoległe kompilacje testowe nie
    # przełączały repozytorium jednocześnie. Przy błędzie pobrania kompilacja idzie na źródłach lokalnych.
    REFRESH=0
    case "$(basename "${POL}")" in
        test_*) GITDIR="${DATA_DIR}/github/gg-test"; REFRESH=1 ;;
        fork-test_*) GITDIR="${DATA_DIR}/github/gg-fork-test"; REFRESH=1 ;;
        fork_*) GITDIR="${DATA_DIR}/github/gg-fork" ;;
        *) GITDIR="${DATA_DIR}/github/gg" ;;
    esac
    if [ ${REFRESH} -eq 1 ] && [ -d "${GITDIR}/.git" ]; then
        (
            flock -w 120 9 || { echo "(${SLEEP}) UWAGA: brak blokady ${GITDIR} — kompilacja na źródłach lokalnych"; exit 0; }
            BRANCH=$(git -C "${GITDIR}" rev-parse --abbrev-ref HEAD)
            if ! GIT_TERMINAL_PROMPT=0 timeout 120 git -C "${GITDIR}" fetch -q origin; then
                echo "(${SLEEP}) UWAGA: git fetch ${GITDIR} nie powiódł się — kompilacja na źródłach lokalnych"
            elif ! ROOT=$(cat "${GITDIR}/.git/ggb-zrodla" 2>/dev/null) || [ -z "${ROOT}" ] \
                || ! git -C "${GITDIR}" merge-base --is-ancestor "${ROOT}" "origin/${BRANCH}" 2>/dev/null; then
                # Commit odniesienia zapisuje synchronizacja źródeł (App\Sources\SourceIdentity) — gałąź, która od niego
                # nie pochodzi, to inny projekt
                echo "(${SLEEP}) UWAGA: origin/${BRANCH} w ${GITDIR} nie pochodzi od commitu odniesienia — kompilacja na źródłach lokalnych"
            elif [ "$(git -C "${GITDIR}" rev-parse HEAD)" != "$(git -C "${GITDIR}" rev-parse "origin/${BRANCH}")" ]; then
                git -C "${GITDIR}" checkout -q -f -B "${BRANCH}" "origin/${BRANCH}" \
                    && echo "(${SLEEP}) Źródła testowe zaktualizowane: $(git -C "${GITDIR}" log -1 --format='%h %s')"
            fi
        ) 9>"${GITDIR}/.git/ggb-update.lock"
    fi
    # Źródła zamówienia: commit zapisany przy składaniu zamówienia (ZRODLA_COMMIT), rozpakowany do katalogu zadania —
    # aktualizacja źródeł trybu w trakcie oczekiwania albo kompilacji nie zmienia kodu zamówienia. Bez commitu
    # (zadanie sprzed zmiany) albo przy błędzie skrypt kompilacji bierze bieżące źródła trybu.
    COMMIT=$(sed -n 's/^ZRODLA_COMMIT=\([0-9a-f]\{40\}\)$/\1/p' "${POL}.run" | head -1)
    SNAPSHOT="${DATA_DIR}/code/zrodla_$(basename "${POL}" .sh)"
    rm -rf "${SNAPSHOT}"
    if [ -n "${COMMIT}" ] && ! git -C "${GITDIR}" merge-base --is-ancestor "$(cat "${GITDIR}/.git/ggb-zrodla" 2>/dev/null)" "${COMMIT}" 2>/dev/null; then
        echo "(${SLEEP}) UWAGA: commit ${COMMIT:0:8} niedostępny albo nie pochodzi od commitu odniesienia — kompilacja na bieżących źródłach"
    elif [ -n "${COMMIT}" ]; then
        if mkdir -p "${SNAPSHOT}" && ( set -o pipefail; git -C "${GITDIR}" archive "${COMMIT}" | tar -x -C "${SNAPSHOT}" ); then
            echo "(${SLEEP}) Źródła zamówienia: commit ${COMMIT:0:8}"
        else
            echo "(${SLEEP}) UWAGA: nie rozpakowano commitu ${COMMIT:0:8} z ${GITDIR} — kompilacja na bieżących źródłach"
            rm -rf "${SNAPSHOT}"
        fi
    fi
    # Skrypt PlatformIO (App\Platformio\PioBuildScript) ma w drugim wierszu „# Silnik: platformio”
    CONTAINER="${DOCKER_PREFIX}_arduino_cli"
    sed -n 2p "${POL}.run" | grep -qx '# Silnik: platformio' && CONTAINER="${DOCKER_PREFIX}_platformio"
    echo "(${SLEEP}) Uruchamiam ${POL} w kontenerze ${CONTAINER}..."
    # timeout w kontenerze zabija całą grupę procesów kompilacji; zewnętrzny — gdyby zawiesił się sam docker exec
    timeout $(( COMPILE_TIMEOUT + 300 )) docker exec "${CONTAINER}" timeout -k 60 ${COMPILE_TIMEOUT} bash -c "${POL}.run"
    COMPILE_RC=$?
    [ ${COMPILE_RC} -eq 124 ] && echo "(${SLEEP}) UWAGA: kompilacja przekroczyła ${COMPILE_TIMEOUT} s i została przerwana"
    ENDCOMP=`date '+%Y-%m-%d %H:%M:%S'`
    echo "(${SLEEP}) END COMPILE ${ENDCOMP}"
    TIMECOMP=$(($(date +%s -d "${ENDCOMP}")-$(date +%s -d "${STARTCOMP}")))
    TIMETOTAL=$(($(date +%s -d "${ENDCOMP}")-$(date +%s -d "${ZADANIE}")))
    echo "(${SLEEP}) Czas kompilacji: ${TIMECOMP}s (ogolem: ${TIMETOTAL}s)"

    BUILD_HASH=$(basename "${POL}" .sh | rev | cut -d'_' -f1 | rev)
    echo "(${SLEEP}) Aktualizacja statusu kompilacji ${BUILD_HASH}..."
    timeout ${EXEC_TIMEOUT} docker exec "${DOCKER_PREFIX}_web" php bin/console app:build:set-status "${BUILD_HASH}"
    echo
fi
