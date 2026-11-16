<?php

/**
 * GUI-Generic Builder
 * PartitionTable.php — tabela partycji ESP32 (plik CSV jak w rdzeniu i w katalogu partitions/ firmware)
 *
 * Z tabeli builder bierze trzy rzeczy: rozmiar pamięci, którą zajmuje (nagłówek obrazu i merged.bin muszą ją objąć),
 * czy firmware da się aktualizować przez OTA (otadata, partycja ota_N i druga partycja aplikacji, do której trafia
 * nowa wersja — „no_ota” rdzenia ma otadata i jedno ota_0) oraz największą partycję aplikacji (limit rozmiaru
 * firmware przy kompilacji).
 * Odcisk układu (nazwy, typy, adresy, rozmiary, flagi) pozwala rozpoznać tabelę firmware identyczną ze schematem
 * rdzenia — taka nie dostaje osobnej pozycji na liście pamięci, żeby to samo firmware nie miało dwóch hashy.
 *
 * @author Goral64
 */

namespace App\Firmware;

use function ctype_digit;
use function explode;
use function file_get_contents;
use function hexdec;
use function implode;
use function is_array;
use function is_bool;
use function is_file;
use function is_int;
use function is_string;
use function max;
use function md5;
use function preg_match;
use function preg_split;
use function str_starts_with;
use function strtr;
use function strtolower;
use function strtoupper;
use function substr;
use function trim;

final readonly class PartitionTable
{
    /** Opcja aktualizacji firmware przez sieć — wymaga partycji OTA */
    public const OTA_OPTION = 'SUPLA_HTTP_UPDATE';

    /**
     * Znacznik w error.log, gdy obraz firmware nie mieści się w partycji aplikacji: „IMAGE_TOO_LARGE <obraz> > <partycja>”
     * (bajty). Wiersz techniczny jak BOARD i OPTIONS — użytkownik dostaje komunikat w języku interfejsu (build.image_too_large).
     */
    public const IMAGE_TOO_LARGE = 'IMAGE_TOO_LARGE';

    private function __construct(
        public int $flashMb,
        public bool $ota,
        public int $appSize,
        public string $layout = '',
    ) {}

    /**
     * Tabela z treści pliku CSV; null — brak partycji (pusty lub błędny plik).
     */
    public static function fromCsv(string $csv): ?self
    {
        $end = 0;
        $next = 0;
        $appSize = 0;
        $otadata = false;
        $otaSlot = false;
        $apps = 0;
        $rows = [];
        foreach (preg_split('/\R/', $csv) ?: [] as $line) {
            $fields = explode(',', explode('#', $line, 2)[0]);
            if (!isset($fields[4])) {
                continue;
            }
            $size = self::number($fields[4]);
            if ($size === null) {
                continue;
            }
            // Pusty adres — partycja zaraz za poprzednią (jak w gen_esp32part)
            $offset = self::number($fields[3]) ?? $next;
            $next = $offset + $size;
            $end = max($end, $next);
            $type = strtolower(trim($fields[1]));
            $subtype = strtolower(trim($fields[2]));
            if ($type === 'app') {
                $appSize = max($appSize, $size);
                $apps++;
                $otaSlot = $otaSlot || preg_match('/^ota_\d+$/', $subtype) === 1;
            }
            $otadata = $otadata || ($type === 'data' && $subtype === 'ota');
            $rows[] = implode(',', [trim($fields[0]), $type, $subtype, $offset, $size, strtolower(trim($fields[5] ?? ''))]);
        }

        return $end > 0 ? new self(self::flashMb($end), $otadata && $otaSlot && $apps > 1, $appSize, md5(implode("\n", $rows))) : null;
    }

    /**
     * Fragment skryptu kompilacji (bash) po udanej kompilacji ESP32: obraz firmware większy niż największa partycja
     * aplikacji z partitions.bin kończy kompilację błędem. Kompilator sprawdza rozmiar sekcji ELF, a obraz .bin ma
     * jeszcze wyrównanie segmentów — bootloader odrzuciłby taki obraz i płytka restartowałaby się w pętli.
     * Wpis tabeli ma 32 bajty: magia 0xAA 0x50, typ (0 — aplikacja), podtyp, adres, rozmiar (little endian);
     * pierwsze słowo wpisu aplikacji modulo 2^24 to 0x0050AA.
     */
    public static function imageSizeCheck(string $image, string $partitions): string
    {
        return strtr(<<<'BASH'
            if [ ${EXIT_CODE} -eq 0 ] && [ -f "{PARTITIONS}" ] && [ -f "{IMAGE}" ]; then
            	APP_MAX=$(od -An -v -tu4 -w32 "{PARTITIONS}" | awk '$1 % 16777216 == 20650 && $3 > m { m = $3 } END { print m + 0 }')
            	APP_IMAGE=$(stat -c %s "{IMAGE}")
            	if [ "${APP_MAX}" -gt 0 ] && [ "${APP_IMAGE}" -gt "${APP_MAX}" ]; then
            		echo "{MESSAGE} ${APP_IMAGE} > ${APP_MAX}" >> error.log
            		EXIT_CODE=1
            	fi
            fi
            BASH, ['{IMAGE}' => $image, '{PARTITIONS}' => $partitions, '{MESSAGE}' => self::IMAGE_TOO_LARGE]);
    }

    /**
     * Rozmiary ze znacznika IMAGE_TOO_LARGE w logu kompilacji; null — log bez znacznika.
     *
     * @return array{image: int, partition: int}|null
     */
    public static function imageTooLarge(string $log): ?array
    {
        return preg_match('/^' . self::IMAGE_TOO_LARGE . ' (\d+) > (\d+)$/m', $log, $match) === 1
            ? ['image' => (int) $match[1], 'partition' => (int) $match[2]]
            : null;
    }

    public static function fromFile(string $path): ?self
    {
        $csv = is_file($path) ? file_get_contents($path) : false;

        return is_string($csv) ? self::fromCsv($csv) : null;
    }

    /**
     * Zapis w katalogu płytek (app_state) — tablica zamiast obiektu.
     *
     * @return array{flash: int, ota: bool, app: int, layout: string}
     */
    public function toArray(): array
    {
        return ['flash' => $this->flashMb, 'ota' => $this->ota, 'app' => $this->appSize, 'layout' => $this->layout];
    }

    /**
     * Ta sama tabela fizycznie. Zapis bez odcisku (katalog sprzed jego dodania) — porównanie rozmiaru pamięci, OTA
     * i aplikacji; zgodne traktujemy jak identyczne, żeby nie wystawić drugiej pozycji dla tej samej tabeli.
     */
    public function sameAs(self $other): bool
    {
        if ($this->layout !== '' && $other->layout !== '') {
            return $this->layout === $other->layout;
        }

        return $this->flashMb === $other->flashMb && $this->ota === $other->ota && $this->appSize === $other->appSize;
    }

    /**
     * Odczyt zapisu z katalogu płytek; null — brak albo niepełny wpis.
     */
    public static function fromArray(mixed $data): ?self
    {
        if (!is_array($data) || !is_int($data['flash'] ?? null) || !is_bool($data['ota'] ?? null) || !is_int($data['app'] ?? null)) {
            return null;
        }

        return new self($data['flash'], $data['ota'], $data['app'], is_string($data['layout'] ?? null) ? $data['layout'] : '');
    }

    /**
     * Liczba z tabeli partycji: szesnastkowo (0x…) albo dziesiętnie z opcjonalnym K / M.
     */
    private static function number(string $value): ?int
    {
        $value = trim($value);
        if (str_starts_with(strtolower($value), '0x')) {
            return preg_match('/^0x[0-9a-f]+$/i', $value) === 1 ? (int) hexdec(substr($value, 2)) : null;
        }
        $unit = strtoupper(substr($value, -1));
        $multiplier = ['K' => 1024, 'M' => 1024 * 1024][$unit] ?? 1;
        $digits = $multiplier === 1 ? $value : substr($value, 0, -1);

        return $digits !== '' && ctype_digit($digits) ? (int) $digits * $multiplier : null;
    }

    /**
     * Koniec ostatniej partycji zaokrąglony w górę do rozmiaru pamięci: 1, 2, 4, 8, 16 albo 32 MB.
     */
    private static function flashMb(int $end): int
    {
        foreach ([1, 2, 4, 8, 16, 32] as $mb) {
            if ($end <= $mb * 1024 * 1024) {
                return $mb;
            }
        }

        return 32;
    }
}
