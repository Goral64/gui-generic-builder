# Dla programisty

## Struktura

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

## Środowisko lokalne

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

## ESP Web Tools

W repozytorium jest gotowa paczka (`web/app/public/esp-web-tools/`) — serwery jej nie budują.
Źródła to submoduł (fork upstreamu, gałąź `ggb`), budowany w kontenerze Node:

```bash
git submodule update --init --recursive
tools/esp-web-tools/build.sh
```

Integralność paczki i jej użycia w szablonach pilnuje test `EspWebToolsIntegrityTest`,
a `deploy.sh` sprawdza po wdrożeniu, czy `/esp-web-tools/install-button.js` odpowiada kodem 200.

## Wdrożenia

Wyłącznie z gita — na serwerze `deploy/deploy.sh`, zdalnie `deploy/remote.sh <cel>`.
Skrypt aktualizuje kod tylko „do przodu”, przebudowuje obrazy, których pliki się zmieniły,
wykonuje migracje, synchronizuje źródła i sprawdza, czy strona odpowiada. Obrazy `db`, `arduino-cli`
i `platformio` przebudowuje się świadomie (`./ggb.sh rebuild <usługa>`).

## Baza danych

Encje Doctrine i migracje w `web/app/src/Entity` oraz `web/app/migrations`.
Tabele: ustawienia i sekrety, konta panelu z dziennikiem działań, historia kompilacji z wersjami i licznikami,
stan zadań harmonogramu.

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

## Instalator

`ggb.sh install` jest w obu gałęziach ten sam. Do sprawdzenia zmian przed wydaniem można wskazać inne
repozytorium i gałęzie:

```bash
GGB_REPO=/ścieżka/do/repozytorium GGB_BRANCH_OLD=old-gg-develop GGB_BRANCH_NEW=develop ./ggb.sh install --advanced
```

Adres `GGB_REPO` w postaci `git@github-ggb:…` uruchamia konfigurację klucza wdrożeniowego (repozytorium prywatne).
