# Pierwsze kroki

## Pierwszy firmware

1. Otwórz stronę buildera (adres z podsumowania instalacji).
2. Wybierz płytkę i rozmiar pamięci. Jeśli masz gotowe urządzenie, poszukaj go na liście szablonów.
3. Zaznacz funkcje, których potrzebujesz. Najechanie na nazwę pokazuje opis.
4. Kliknij **Generuj**. Kompilacja ESP8266 trwa około minuty, ESP32 dwie do trzech.

Po kompilacji pojawia się okno z trzema możliwościami:

- **Zainstaluj** — wgranie przez USB prosto z przeglądarki (ESP Web Tools). Działa w Chrome i Edge, a strona musi
  być otwarta przez `localhost` albo HTTPS.
- **Pobierz** — plik `.bin` do wgrania własnym programem.
- **Link do aktualizacji** — adres do wklejenia w urządzeniu, które już ma GUI-Generic (aktualizacja przez sieć).

Każde zamówienie ma swój GUID. Warto go zapisać: po wybraniu płytki „Zdefiniowana przez GUID” builder odtworzy
ten sam zestaw opcji, także na nowszej wersji firmware.

## Tryby

Builder może kompilować z kilku źródeł naraz, każde pod swoim adresem:

- `/` — główna gałąź repozytorium,
- `/test` — gałąź testowa tego samego repozytorium,
- `/fork` i `/fork-test` — drugie repozytorium (fork) i jego gałąź testowa.

Tryb jest dostępny, gdy w panelu ma ustawione repozytorium i gałąź.

## Konwerter konfiguracji (nowa wersja)

Strona `/converter` przerabia konfigurację ze starego GUI-Generic na nowe. Wskazujesz plik `.dat` zapisany
w starym firmware (Narzędzia → Zapisz konfigurację), a dostajesz kopię `.tar` do wczytania w GUI-Generic NX.
Przenoszone są dane dostępowe i to, co nowe firmware obsługuje: przekaźniki, przyciski, rolety, popularne czujniki.
Czego nie da się przenieść, strona wypisuje w uwagach. Plik z hasłami nie opuszcza przeglądarki.

## Panel

Panel administracyjny jest pod `/set-panel`. Logujesz się kontem założonym przy instalacji.
Co tam jest, opisuje [panel.md](panel.md).
