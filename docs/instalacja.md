# Instalacja

Builder działa w kontenerach Dockera, więc na komputerze nie trzeba instalować PHP, bazy danych ani kompilatorów.
Wszystko robi jeden skrypt.

## Czego potrzeba

- komputer albo serwer z Ubuntu lub Debianem (zwykły procesor x86-64),
- około 20 GB wolnego miejsca na jedną wersję buildera, 40 GB na obie,
- co najmniej 4 GB pamięci,
- internet,
- zwykłe konto użytkownika z prawem do `sudo` (nie root).

Na Windows da się to uruchomić w WSL2 z Ubuntu — dalej wszystko wygląda tak samo.

## Instalacja krok po kroku

Pobierz skrypt i uruchom instalację:

```bash
curl -fsSLO https://raw.githubusercontent.com/Goral64/gui-generic-builder/main/ggb.sh
chmod +x ggb.sh
./ggb.sh install
```

Skrypt najpierw zada kilka pytań, a potem już sam wszystko zrobi.

1. **Która wersja?** Stara kompiluje GUI-Generic, nowa — GUI-Generic NX. Można zainstalować obie, działają obok siebie.
2. **Sprawdzenie komputera.** Jeśli brakuje miejsca albo internetu, skrypt powie to od razu, zanim cokolwiek pobierze.
3. **Docker.** Gdy go nie ma, skrypt zaproponuje instalację. Po niej trzeba się wylogować, zalogować ponownie
   i jeszcze raz wpisać `./ggb.sh install`.
4. **Źródła firmware.** Do wyboru repozytorium autora (krycha88), fork (Goral64) albo własny adres.
   Jeśli nie wiesz, co wybrać, zostaw pierwszą pozycję. Przy prywatnym repozytorium skrypt poprosi o token z GitHuba.
5. **Login i hasło do panelu.** Hasło musi mieć co najmniej 12 znaków. Sam Enter oznacza, że skrypt je wymyśli
   i pokaże na końcu.

Potem zaczyna się właściwa instalacja. Najdłużej trwa budowanie obrazów (kilkanaście minut), bo pobierane są
rdzenie Arduino dla ESP8266 i ESP32. Na końcu skrypt wypisze adres strony i panelu.

Domyślnie stara wersja jest pod `http://localhost/`, nowa pod `http://localhost:82/`. Jeśli port jest zajęty,
skrypt weźmie następny wolny i poda go w podsumowaniu.

## Gdy instalacja się przerwie

Wystarczy uruchomić `./ggb.sh install` jeszcze raz i wybrać tę samą wersję. Skrypt pamięta, co już zrobił,
i dokończy od tego miejsca.

## Więcej pytań

`./ggb.sh install --advanced` pyta dodatkowo o katalog instalacji, nazwę projektu, porty, katalog kopii
zapasowych, gałąź źródeł i o PlatformIO (drugi kompilator w nowej wersji, kolejne kilkanaście GB).

## Usunięcie

W katalogu instalacji:

```bash
./ggb.sh uninstall
```

Skrypt usuwa kontenery, bazę i obrazy. Katalog z kodem i kopie zapasowe zostają — można je skasować ręcznie.
