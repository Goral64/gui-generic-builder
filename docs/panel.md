# Panel administracyjny

Adres: `/set-panel`. Logowanie loginem i hasłem (okienko przeglądarki).

## Zakładki

- **Monitoring** — kolejka kompilacji, obciążenie maszyny, historia kompilacji z czasem i wynikiem.
  Po kliknięciu w zamówienie widać jego opcje, skrypt kompilacji i dziennik błędu.
- **Stan** — wersje źródeł w każdym trybie, stan usług, przyciski do aktualizacji buildera i restartu kompilatorów.
- **Harmonogram** — zadania okresowe (synchronizacja źródeł, porządki, kopie). Każde można uruchomić od ręki.
- **Ustawienia** — wszystko, co da się zmienić bez grzebania w plikach: repozytoria i gałęzie, poczta, reCAPTCHA,
  limity kompilacji, przerwa techniczna.
- **Rdzenie Arduino** — zainstalowane wersje rdzeni ESP8266 i ESP32 i ich zmiana; w nowej wersji także
  składniki PlatformIO.
- **Płytki** — które płytki są w formularzu.
- **Konta** — konta panelu. Zarządza nimi tylko supervisor, czyli konto założone przy instalacji.
- **Dziennik** — kto i co zmienił.
- **Diagnostyka** — procesy w kontenerach kompilacji, przydatne, gdy coś się zawiesi.

Nowa wersja ma jeszcze zakładkę **Konwerter** ze zgłoszeniami z konwertera konfiguracji.

## Najczęstsze ustawienia

**Źródła firmware** (Ustawienia → GitHub): adres repozytorium, gałąź główna i testowa, osobno dla forka.
Prywatne repozytorium wymaga tokenu. Po zmianie uruchom w Harmonogramie synchronizację źródeł albo poczekaj,
aż zrobi to sama.

**Poczta**: builder wysyła powiadomienia o nieudanych kompilacjach. Bez ustawionej poczty po prostu ich nie wysyła.

**reCAPTCHA**: chroni formularz przed automatami. W domu i w sieci lokalnej nie jest potrzebna; na stronie
wystawionej do internetu warto ją włączyć (dwa klucze od Google).

**Limity kompilacji**: ile kompilacji może iść naraz i ile rdzeni procesora dostają. Domyślne wartości
dobierają się do maszyny.

**PlatformIO** (tylko nowa wersja): włączane osobno dla każdego trybu. Wtedy w formularzu pojawia się wybór
kompilatora.

Gdy środowisko w `platformio.ini` firmware ma `custom_sdkconfig` (np. mniejsze bufory TLS dla ESP32-S2), builder
raz buduje do niego biblioteki ESP-IDF, w tle, kilka minut, i używa ich w obu kompilatorach. Stan widać w „Rdzeniach
Arduino”. Do tego czasu zamówienia kompilują się na zwykłych bibliotekach.

**Przerwa techniczna**: strona pokazuje komunikat zamiast formularza. Panel działa dalej.

## To samo z konsoli

```bash
./ggb.sh console app:settings:list            # wszystkie ustawienia
./ggb.sh console app:settings:set <klucz> <wartość>
./ggb.sh console app:admin:create <login>     # nowe konto panelu
./ggb.sh console app:admin:password <login>   # zmiana hasła
```
