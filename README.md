# GUI-Generic Builder

Strona do zamawiania firmware [GUI-Generic](https://github.com/krycha88/GUI-Generic) i
[GUI-Generic NX](https://github.com/krycha88/GUI-Generic-NX) dla ESP8266 i ESP32.
Wybierasz w przeglądarce płytkę, rozmiar pamięci i funkcje, a builder kompiluje gotowy plik `.bin`
i pozwala wgrać go przez USB prosto z przeglądarki.

Działające strony: <https://gui-generic-builder.supla.io/> (GUI-Generic)
i <https://gui-generic-builder-new.supla.io/> (GUI-Generic NX). To repozytorium jest dla tych, którzy chcą postawić
własną kopię albo coś w builderze zmienić.

![Strona buildera](docs/img/strona.png)

## Dwie wersje

- **stara** (gałąź `old-gg`) — kompiluje GUI-Generic,
- **nowa** (gałąź `main`) — kompiluje GUI-Generic NX, następcę starego firmware. Ma też konwerter konfiguracji
  ze starego firmware na nowy (`/converter`) i drugi kompilator do wyboru, PlatformIO.

Mogą działać obok siebie na jednym komputerze.

## Instalacja

Potrzebny jest Linux (Ubuntu albo Debian, także w WSL2), około 20 GB miejsca na wersję i 4 GB pamięci.

```bash
curl -fsSLO https://raw.githubusercontent.com/Goral64/gui-generic-builder/main/ggb.sh
chmod +x ggb.sh
./ggb.sh install
```

Skrypt zapyta o wersję, źródła firmware i hasło do panelu, a resztę zrobi sam: zainstaluje Dockera, jeśli go nie ma,
pobierze kod, zbuduje kontenery z kompilatorami i uruchomi stronę. Trwa to kilkanaście minut.

Szczegóły: [docs/instalacja.md](docs/instalacja.md).

## Jak to działa

Formularz powstaje z opisu opcji, który jest w źródłach firmware, więc zawsze pasuje do aktualnej wersji.
Po kliknięciu „Generuj” zamówienie trafia do kolejki, kompiluje je `arduino-cli` (albo PlatformIO) w osobnym
kontenerze, a wynik można pobrać, wgrać przez [ESP Web Tools](https://esphome.github.io/esp-web-tools/) albo
podać urządzeniu jako adres aktualizacji. Takie samo zamówienie kompiluje się tylko raz — kolejna osoba dostaje
gotowy plik.

Ustawienia (repozytoria, poczta, limity) zmienia się w panelu pod `/set-panel`.

## Dokumentacja

- [Instalacja](docs/instalacja.md)
- [Pierwsze kroki](docs/pierwsze-kroki.md)
- [Panel administracyjny](docs/panel.md)
- [Aktualizacja i kopie zapasowe](docs/aktualizacja-i-kopie.md)
- [Gdy coś nie działa](docs/problemy.md)
- [Dla programisty](docs/dla-programisty.md)

## Wsparcie

Jeśli builder albo GUI-Generic Ci się przydał, możesz postawić nam kawę na
[buycoffee.to](https://buycoffee.to/gui-generic-and-builder) albo przez [PayPal](https://paypal.me/GUIGenericIBuilder).

## Licencja

Kod buildera jest udostępniony na licencji MIT (plik `LICENSE`). Elementy pochodzące z innych projektów
zachowują swoje licencje:

- ESP Web Tools (`web/app/public/esp-web-tools/`, submoduł `esp-web-tools/`)
  — Apache-2.0,
- style strony konfiguracyjnej z biblioteki supla-device (`web/app/public/styles/sdg.css`) — GPL-2.0.

Firmware kompilowany przez builder powstaje ze źródeł GUI-Generic i biblioteki supla-device i podlega
ich licencjom.
