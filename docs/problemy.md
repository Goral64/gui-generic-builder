# Gdy coś nie działa

Zacznij od `./ggb.sh status` w katalogu instalacji — pokaże, które usługi działają i czy strona odpowiada.

## Instalacja

**„to konto nie ma dostępu do Dockera”** — po instalacji Dockera trzeba się wylogować i zalogować ponownie.
Potem jeszcze raz `./ggb.sh install`.

**„za mało miejsca na dysku”** — obrazy z rdzeniami Arduino zajmują kilkanaście GB. Zwolnij miejsce albo
zainstaluj tylko jedną wersję.

**Budowanie obrazów kończy się błędem** — prawie zawsze to przerwa w połączeniu przy pobieraniu rdzeni.
Uruchom `./ggb.sh install` ponownie, dokończy od tego miejsca.

**„Nie mam dostępu do repozytorium”** — repozytorium jest prywatne albo adres ma literówkę. Do prywatnego potrzebny
jest token z GitHuba z prawem odczytu.

**„katalog już istnieje”** — w tym miejscu jest już instalacja. `./ggb.sh status` pokaże, czy działa.

## Strona

**Strona się nie otwiera** — sprawdź port w podsumowaniu instalacji albo w `./ggb.sh status`. Po starcie
kontenerów aplikacja potrzebuje chwili, zanim zacznie odpowiadać.

**Formularz jest pusty albo strona pokazuje, że źródła są niedostępne** — builder nie pobrał źródeł firmware.
Sprawdź repozytorium i gałąź w panelu (Ustawienia → GitHub), potem:

```bash
./ggb.sh console app:sources:sync
```

**Przycisk „Zainstaluj” nie działa** — wgrywanie przez USB wymaga Chrome albo Edge i adresu `localhost` lub HTTPS.
Pod adresem w rodzaju `http://192.168.1.10` przeglądarka na to nie pozwala.

## Kompilacja

**„Serwer zajęty” / „Twoje zadanie jeszcze oczekuje”** — kolejka jest pełna albo kompilacja trwa dłużej niż
strona czeka. Kliknij Generuj ponownie za chwilę; kompilacja nie zaczyna się od nowa.

**„Błąd generowania”** — pod komunikatem jest dziennik kompilatora. Najczęstsze przyczyny to firmware większy
niż wybrana pamięć (wyłącz część funkcji albo wybierz większy rozmiar) i połączenie opcji, których firmware
razem nie obsługuje. Ten sam dziennik jest w panelu, w Monitoringu.

**Kompilacje stoją w kolejce i nic się nie dzieje** — zajrzyj do panelu: Stan i Diagnostyka. Zwykle pomaga:

```bash
./ggb.sh restart automation arduino-cli
```

## Nic nie pomaga

```bash
./ggb.sh logs web          # błędy aplikacji
./ggb.sh logs scheduler    # zadania harmonogramu
```

Z tym, co tam widać, można założyć zgłoszenie na GitHubie.
