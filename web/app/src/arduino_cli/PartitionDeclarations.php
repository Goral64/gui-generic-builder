<?php

/**
 * GUI-Generic Builder
 * PartitionDeclarations.php — tabele partycji firmware (sekcja „PARTITIONS” w builder.yaml)
 *
 * Format: PARTITIONS: { zigbee_zczr_4mb: { name: …, soc: { only: [esp32c6] }, en: { name: … } } } — klucz to nazwa
 * pliku partitions/<klucz>.csv w repozytorium firmware. Opisane tabele pojawiają się na liście pamięci FLASH obok
 * schematów rdzenia; plik bez opisu builder pomija. Rozmiar pamięci i OTA builder odczytuje z samej tabeli.
 * Bez sekcji w builder.yaml obowiązują opisy domyślne (DEFAULTS) tabel, które SuplaDeviceGUI ma w partitions/ — do czasu,
 * aż sekcja pojawi się w firmware; opis z builder.yaml zawsze wygrywa.
 *
 * @author Goral64
 */

namespace arduino_cli;

use function array_filter;
use function array_keys;
use function array_values;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function str_starts_with;

final readonly class PartitionDeclarations
{
    public const SECTION = 'PARTITIONS';

    /** Prefiks identyfikatora pamięci FLASH dla tabeli firmware (schematy rdzenia: „PartitionScheme=”) */
    public const PREFIX = 'Partitions=';

    /** Opisy tabel, gdy builder.yaml nie ma sekcji PARTITIONS (jedna nazwa po angielsku, jak schematy rdzenia; tabele bez pliku w źródłach builder i tak pomija) */
    public const DEFAULTS = [
        'zigbee_zczr_4mb' => ['name' => 'Zigbee 4MB (3.75MB No OTA/128KB SPIFFS)', 'soc' => ['only' => ['esp32c6']]],
        'zigbee_zczr_8mb_ota' => ['name' => 'Zigbee 8MB (3.75MB APP with OTA/128KB SPIFFS)', 'soc' => ['only' => ['esp32c6']]],
    ];

    /**
     * @param array<string, array{names: array<string, string>, only: list<string>, exclude: list<string>}> $partitions
     */
    private function __construct(private array $partitions) {}

    /**
     * @param array<mixed> $config zawartość builder.yaml
     */
    public static function fromConfig(array $config): self
    {
        $section = $config[self::SECTION] ?? self::DEFAULTS;
        $partitions = [];
        foreach (is_array($section) ? $section : [] as $file => $data) {
            $file = (string) $file;
            if (preg_match('/^[A-Za-z0-9_-]+$/', $file) !== 1 || !is_array($data) || !is_string($data['name'] ?? null)) {
                continue;
            }
            // builder.yaml: nazwa główna i en (nazwy techniczne — bez tłumaczeń na inne języki)
            $names = ['pl' => $data['name']];
            if (is_array($data['en'] ?? null) && is_string($data['en']['name'] ?? null)) {
                $names['en'] = $data['en']['name'];
            }
            $soc = is_array($data['soc'] ?? null) ? $data['soc'] : [];
            $partitions[$file] = ['names' => $names, 'only' => self::socList($soc['only'] ?? null), 'exclude' => self::socList($soc['exclude'] ?? null)];
        }

        return new self($partitions);
    }

    /**
     * Tabele dostępne na układzie (pole „soc”: only / exclude; bez pola — każdy układ ESP32).
     *
     * @return list<string> nazwy plików
     */
    public function forSoc(string $soc): array
    {
        if (!str_starts_with($soc, 'esp32')) {
            return [];
        }

        return array_values(array_filter(
            array_keys($this->partitions),
            fn(string $file): bool => ($this->partitions[$file]['only'] === [] || in_array($soc, $this->partitions[$file]['only'], true))
                && !in_array($soc, $this->partitions[$file]['exclude'], true),
        ));
    }

    /**
     * Nazwa tabeli w języku interfejsu: polska albo angielska (brak angielskiej — polska).
     */
    public function label(string $file, ?string $lang): string
    {
        $names = $this->partitions[$file]['names'] ?? [];

        return ($lang ?? 'pl') === 'pl' ? ($names['pl'] ?? $file) : ($names['en'] ?? $names['pl'] ?? $file);
    }

    /**
     * Nazwa pliku tabeli z identyfikatora pamięci FLASH („Partitions=<plik>”); null — schemat rdzenia lub ESP8266.
     */
    public static function fileFromFlashSize(string $flashSize): ?string
    {
        return preg_match('/(?:^|[:,])' . self::PREFIX . '([A-Za-z0-9_-]+)$/', $flashSize, $match) === 1 ? $match[1] : null;
    }

    /**
     * @return list<string>
     */
    private static function socList(mixed $list): array
    {
        $result = [];
        foreach (is_array($list) ? $list : [] as $soc) {
            if (is_string($soc)) {
                $result[] = $soc;
            }
        }

        return $result;
    }
}
