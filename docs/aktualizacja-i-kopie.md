# Aktualizacja i kopie zapasowe

Wszystkie polecenia wpisuje się w katalogu instalacji.

## Aktualizacja buildera

```bash
./ggb.sh upgrade
```

Skrypt czeka, aż skończą się trwające kompilacje, robi kopię bazy, pobiera nowy kod i przebudowuje to, co się
zmieniło. Jeśli coś pójdzie nie tak, kod zostaje na poprzedniej wersji.

To samo można zrobić z panelu: Stan → Aktualizuj builder.

Źródła firmware aktualizują się same, według harmonogramu. Tryb główny przechodzi na nową wersję firmware dopiero
wtedy, gdy autor ją wyda; tryby testowe biorą najnowszy stan gałęzi przed każdą kompilacją.

## Kopie zapasowe

Builder codziennie zapisuje zrzut bazy i pliki `.env` w katalogu kopii (domyślnie `~/ggb-backup`).
Kopie starsze niż 14 dni usuwa sam.

Kopia na żądanie:

```bash
./ggb.sh backup
```

Najważniejszy jest plik `.env` z katalogu instalacji. Jest w nim klucz, którym zaszyfrowane są tokeny i hasła
zapisane w panelu. Bez niego trzeba je będzie wpisać od nowa. Warto mieć jego kopię gdzieś poza tym komputerem.

## Codzienne polecenia

```bash
./ggb.sh status          # co działa, adresy, kolejka kompilacji, miejsce na dysku
./ggb.sh stop            # zatrzymanie (czeka na koniec kompilacji)
./ggb.sh start
./ggb.sh restart web     # restart jednej usługi
./ggb.sh logs web        # podgląd logów
```
