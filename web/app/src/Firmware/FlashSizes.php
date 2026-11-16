<?php

namespace App\Firmware;

use arduino_cli\BoardCatalog;

use function in_array;
use function is_string;
use function json_encode;
use function str_contains;

/**
 * @author Goral64
 */
class FlashSizes
{
    public const SIZES // @formatter:off
        = [
            "eesz=1M64" => "1MB (FS:64KB OTA:~470KB)",
            "eesz=2M64" => "2MB (FS:64KB OTA:~992KB)",
            "eesz=4M1M" => "4MB (FS:1MB OTA:~1019KB)",
            "eesz=8M6M" => "8MB (FS:6MB OTA:~1019KB)",
            "eesz=16M14M" => "16MB (FS:14MB OTA:~1019KB)",
            "PartitionScheme=min_spiffs" => "Minimal SPIFFS (1.9MB APP with OTA/190KB SPIFFS)",
        ];
    // @formatter:on
    /** @var list<string> */
    private array $validFlashSizes = ["eesz=1M64", "eesz=2M64", "eesz=4M1M", "PartitionScheme=min_spiffs" /* "eesz=8M6M", "eesz=16M14M" */];

    /** @return array<string, string> */
    public static function getSizes(): array
    {
        return self::SIZES;
    }

    public static function getSizeName(mixed $id): string
    {
        if (is_string($id) && isset(self::SIZES[$id])) {
            return self::SIZES[$id];
        }
        return "";
    }

    /** @return list<string> */
    public function getValidFlashSizes(): array
    {
        return $this->validFlashSizes;
    }

    public function validFlashSize(mixed $flashSizeId): bool
    {
        return in_array($flashSizeId, $this->validFlashSizes);
    }

    /**
     * Czy rozmiar pamięci należy do opcji wybranej płytki: ESP8266 ma „eesz”, ESP32 „PartitionScheme”.
     * Sama lista dozwolonych rozmiarów nie wystarcza — para płytka + rozmiar z innego układu daje błędne FQBN
     * i kompilacja kończy się błędem „invalid option”.
     */
    public function validForBoard(string $flashSizeId, string $boardId): bool
    {
        return in_array($flashSizeId, self::getFlashSizes($boardId), true);
    }

    /**
     * Rozmiary pamięci płytki (FQBN albo etykieta układu z szablonu) — z opcji rdzenia zawężonych ustawieniami
     * płytki w panelu (BoardCatalog).
     *
     * @return ($json is true ? string : array<string, string>) nazwa => identyfikator albo JSON listy {name, id, ota}
     */
    public static function getFlashSizes(mixed $boardId, bool $json = false): array|string
    {
        $catalog = BoardCatalog::current();
        $boardId = is_string($boardId) ? $boardId : '';
        $fqbn = !str_contains($boardId, ':') ? ($catalog->fqbnForSoc(Soc::of($boardId)) ?? '') : $boardId;
        $sizes = $catalog->flashSizes($fqbn);
        if (!$json) {
            return $sizes;
        }
        // Pozycja bez partycji OTA — formularz blokuje przy niej aktualizację przez sieć
        $withoutOta = $catalog->flashSizesWithoutOta($fqbn);
        $result = [];
        foreach ($sizes as $name => $id) {
            $result[] = ["name" => $name, "id" => $id, "ota" => !in_array($id, $withoutOta, true)];
        }

        return (string) json_encode($result);
    }

}
