# GUI-Generic Builder

Aplikacja webowa do generowania firmware [GUI-Generic](https://github.com/krycha88/GUI-Generic)
dla układów ESP8266 i ESP32. Użytkownik wybiera w przeglądarce płytkę, rozmiar pamięci i zestaw funkcji,
a builder kompiluje dla niego gotowy plik `.bin` i pozwala wgrać go wprost z przeglądarki.

## Jak to działa

1. **Wybór opcji** — formularz na stronie głównej powstaje z opisu opcji w źródłach firmware (`builder.json`
   w starym GUI-Generic, `builder.yaml` w nowym), więc lista funkcji jest zawsze zgodna z wersją źródeł.
2. **Zlecenie kompilacji** — po wysłaniu formularza powstaje plik zlecenia w katalogu danych; kolejkę obsługuje
   usługa `automation` (cron co minutę, kilka zleceń równolegle).
3. **Kompilacja** — wykonuje ją `arduino-cli` w osobnym kontenerze, z zainstalowanymi rdzeniami ESP8266 i ESP32.
   W nowej wersji można w formularzu wybrać zamiast niego PlatformIO.
4. **Wynik** — gotowy firmware trafia do katalogu danych, a użytkownik dostaje odnośnik do pobrania,
   adres do aktualizacji OTA oraz przycisk instalacji przez [ESP Web Tools](https://esphome.github.io/esp-web-tools/)
   (Web Serial — wymaga przeglądarki opartej na Chromium i połączenia HTTPS albo adresu `localhost`).

Identyczne zamówienie (te same opcje i wersja, w starej wersji także język) rozpoznawane jest po skrócie hasha —
firmware kompilowany jest raz, kolejne osoby dostają gotowy plik.

## Konwerter konfiguracji

W nowej wersji jest też strona `/converter`, która przerabia konfigurację ze starego GUI-Generic na nowy.
Wystarczy wskazać plik `.dat` zapisany w starym firmware (Narzędzia → Zapisz konfigurację), a strona zrobi z niego
kopię `.tar`, którą wczytuje się w nowym GUI-Generic. Przenoszone są dane dostępowe (WiFi, serwer, GUID, AUTHKEY,
login) i to, co nowy firmware potrafi obsłużyć: przekaźniki, przyciski, rolety, popularne czujniki. Kanały w miarę
możliwości dostają te same numery co w starym urządzeniu, więc w Supla Cloud zostają ich ustawienia. Czego nie da
się przenieść albo co dostaje nowy kanał, strona wypisuje w uwagach.

Konwersja odbywa się w całości w przeglądarce, plik z hasłami nie trafia na serwer. Jeśli coś pójdzie nie tak,
można wysłać zgłoszenie z kopią pliku, z której wcześniej usuwane są hasła, klucze i linki.

## Dwie generacje

Builder występuje w dwóch wersjach, różniących się generacją biblioteki SuplaDevice,
wobec której kompilowany jest firmware:

- **stara** (gałąź `main`) — publiczne źródła GUI-Generic,
- **nowa** (gałąź `new-gg`) — nowsza generacja SuplaDevice; źródła są na razie w repozytorium prywatnym,
  więc instalacja pyta o token dostępu.

Wersję wybiera się przy `./ggb.sh install`; obie mogą działać obok siebie — to osobne projekty
Docker Compose, z własnymi portami, katalogiem danych i bazą.

## Usługi

| Usługa | Rola |
|---|---|
| `web` | Apache + PHP 8.4, aplikacja Symfony 7.4 (strona, panel administracyjny, API) |
| `db` | MariaDB — ustawienia, konta panelu, historia kompilacji, liczniki |
| `arduino-cli` | kompilator z rdzeniami ESP8266/ESP32 |
| `automation` | kolejka kompilacji (cron) |
| `scheduler` | harmonogram zadań Symfony: synchronizacja źródeł, porządki, kopie zapasowe |
| `init` | jednorazowe przygotowanie katalogu danych przy starcie |
| `platformio` | drugi kompilator (PlatformIO z platformą pioarduino), do wyboru w formularzu nowej wersji |

Konfiguracja dzieli się na dwie części: **budowa i start kontenerów** (plik `.env` — porty, hasła bazy, klucz
szyfrowania) oraz **ustawienia runtime** (baza danych, zmieniane w panelu: repozytoria GUI-Generic, poczta,
reCAPTCHA, limity kompilacji, harmonogram).

## Instalacja

Wymagania: Ubuntu (20.04 lub nowsze) albo inna dystrybucja z Dockerem, ok. 15 GB miejsca na obrazy i rdzenie
Arduino.

```bash
# skopiuj ggb.sh na docelową maszynę i uruchom
./ggb.sh install
```

Skrypt przeprowadzi przez wszystkie kroki:

1. sprawdzi Dockera i w razie potrzeby zainstaluje go z oficjalnego repozytorium,
2. zapyta o wersję (stara/nowa), katalog, nazwę projektu i porty,
3. pobierze kod z tego repozytorium,
4. wygeneruje `.env` z hasłami bazy, `APP_SECRET` i kluczem szyfrowania sekretów,
5. **zweryfikuje kompletność konfiguracji** — bez tego instalacja nie ruszy dalej,
6. zbuduje obrazy i uruchomi kontenery (najdłużej trwa `arduino-cli` — pobiera rdzenie),
7. wykona migracje bazy,
8. zapyta o repozytorium GUI-Generic i pobierze źródła,
9. zapisze listy rdzeni i płytek,
10. założy konto supervisora panelu.

Po instalacji strona odpowiada pod `http://<adres>:<port>/`, a panel pod `/set-panel`.
W panelu zostaje uzupełnić pocztę (powiadomienia o błędach kompilacji) i — opcjonalnie — reCAPTCHA.

### PlatformIO (nowa wersja)

Domyślnie kompiluje Arduino CLI. PlatformIO włącza się w panelu osobno dla każdego trybu (ustawienia
`compile.platformio_*`) — wtedy w formularzu pojawia się wybór kompilatora. Pakiety PlatformIO (ok. 10 GB)
pobiera harmonogram po pierwszym uruchomieniu; ich stan widać w panelu na stronie rdzeni.
Zamówienie skompilowane przez PlatformIO ma własny GUID, więc nie miesza się z zamówieniami Arduino.

### reCAPTCHA jest opcjonalna

Ochrona formularza działa, gdy w panelu zaznaczono **Włącz ochronę reCAPTCHA** i wpisano **oba** klucze
(witryny i tajny). Odznaczenie przełącznika wyłącza weryfikację, ale **nie kasuje kluczy** — można wrócić
do ochrony bez ich ponownego wpisywania. Przy wyłączonej ochronie skrypt Google nie jest wczytywany,
a formularz działa bez weryfikacji; to wygodne przy instalacji lokalnej albo w sieci wewnętrznej.
Instalacja wystawiona publicznie powinna mieć reCAPTCHA włączoną.

## Codzienne używanie

Wszystkim zarządza skrypt `ggb.sh` z katalogu instalacji:

```bash
./ggb.sh status                      # usługi, kody HTTP, kolejka kompilacji, miejsce na dysku
./ggb.sh check                       # weryfikacja .env i web/app/.env
./ggb.sh start | stop | restart      # całość albo wybrane usługi, np. restart web scheduler
./ggb.sh logs web                    # podgląd logów na żywo
./ggb.sh console app:settings:list   # php bin/console w kontenerze web
./ggb.sh backup                      # kopia bazy i plików .env
./ggb.sh upgrade                     # kopia + aktualizacja kodu i kontenerów
./ggb.sh rebuild arduino-cli         # ręczna przebudowa obrazu
```

Operacje, które przerwałyby trwającą kompilację (zatrzymanie `automation`, `arduino-cli`, przebudowa obrazów),
czekają na opróżnienie kolejki — maksymalnie 10 minut. `--force` pomija czekanie.

### Panel administracyjny (`/set-panel`)

Logowanie HTTP Basic, konta zakładane z konsoli (`app:admin:create`); jedno z nich ma rolę supervisora
i jako jedyne zarządza kontami. Panel pokazuje stan usług i źródeł, pozwala zmienić wszystkie ustawienia
runtime, uruchomić zadanie harmonogramu poza kolejnością i przejrzeć dziennik działań administratorów.

### Kopie zapasowe

Zadanie `schedule.backup_database` wykonuje codziennie zrzut bazy i archiwum plików `.env`
do katalogu wskazanego zmienną `BACKUP_DIR` (domyślnie `./backups`). Kopie starsze niż `backup.keep_days`
(domyślnie 14) są usuwane — wyłącznie te utworzone przez buildera, pliki o innych nazwach pozostają nietknięte.
Kopię na żądanie robi `./ggb.sh backup`.

### Harmonogram

Zadania okresowe (synchronizacja źródeł GUI-Generic, listy rdzeni i płytek, czyszczenie nieudanych kompilacji
i starych plików, powiadomienia o błędach, kopie zapasowe) wykonuje usługa `scheduler` według wyrażeń cron
z ustawień `schedule.*`. Puste wyrażenie wyłącza zadanie. Stan ostatniego wykonania widać w panelu.

## Dla programisty

### Struktura

```
app_data/      dane aplikacji: źródła GUI-Generic, kolejka, firmware (poza repozytorium)
arduino-cli/   obraz kompilatora (rdzenie ESP8266/ESP32)
automation/    skrypty kolejki kompilacji i crontab
db/            obraz MariaDB
deploy/        wdrożenia: deploy.sh (na serwerze) i remote.sh (przez SSH)
esp-web-tools/ submoduł ze źródłami ESP Web Tools (fork)
init/          przygotowanie katalogu danych
platformio/    drugi kompilator (PlatformIO)
tools/         narzędzia pomocnicze (budowanie ESP Web Tools)
web/app/       aplikacja Symfony (src, templates, public, tests)
ggb.sh         zarządzanie instalacją
```

### Środowisko lokalne

PHP nie jest potrzebne na maszynie — wszystkie polecenia wykonuje się w kontenerze:

```bash
docker compose exec -T web php bin/console <komenda>
docker compose exec -T web vendor/bin/phpunit
docker compose exec -T web vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec -T web sh -c 'PHP_CS_FIXER_IGNORE_ENV=1 vendor/bin/php-cs-fixer fix --dry-run --diff src/<katalog>'
```

Do pracy w trybie deweloperskim służy `WEB_TARGET=dev` w `.env` (obraz z Xdebugiem i pakietami dev).
Xdebug startuje na żądanie (`XDEBUG_TRIGGER=1` albo rozszerzenie przeglądarki).

Formatowanie: reguły `@PER-CS3.0` obejmują `src`, `tests`, `config` i `migrations`, ale starszy kod
(`src/Config`, `src/arduino_cli`) nie był nigdy formatowany — uruchamiaj php-cs-fixer na plikach swojej zmiany,
nie na całym katalogu.

### ESP Web Tools

W repozytorium jest gotowa paczka (`web/app/public/esp-web-tools/`) — serwery jej nie budują.
Źródła to submoduł (fork upstreamu, gałąź `ggb`), budowany w kontenerze Node:

```bash
git submodule update --init --recursive
tools/esp-web-tools/build.sh
```

Integralność paczki i jej użycia w szablonach pilnuje test `EspWebToolsIntegrityTest`,
a `deploy.sh` sprawdza po wdrożeniu, czy `/esp-web-tools/install-button.js` odpowiada kodem 200.

### Wdrożenia

Wyłącznie z gita — na serwerze `deploy/deploy.sh`, zdalnie `deploy/remote.sh <cel>`.
Skrypt aktualizuje kod tylko „do przodu”, przebudowuje obrazy, których pliki się zmieniły,
wykonuje migracje, synchronizuje źródła i sprawdza, czy strona odpowiada. Obrazy `db`, `arduino-cli`
i `platformio` przebudowuje się świadomie (`./ggb.sh rebuild <usługa>`).

### Baza danych

Encje Doctrine i migracje w `web/app/src/Entity` oraz `web/app/migrations`.
Tabele: ustawienia i sekrety, konta panelu z dziennikiem działań, historia kompilacji z wersjami i licznikami,
stan zadań harmonogramu.

## Licencja

Kod buildera jest udostępniony na licencji MIT (plik `LICENSE`). Elementy pochodzące z innych projektów
zachowują swoje licencje:

- ESP Web Tools (`web/app/public/esp-web-tools/`, submoduł `esp-web-tools/`)
  — Apache-2.0,
- style strony konfiguracyjnej z biblioteki supla-device (`web/app/public/styles/sdg.css`) — GPL-2.0.

Firmware kompilowany przez builder powstaje ze źródeł GUI-Generic i biblioteki supla-device i podlega
ich licencjom.
