<?php

/**
 * GUI-Generic Builder
 * PartitionRules.php — opcje dostępne tylko z wybranymi tabelami partycji firmware (pole „partitions” w builder.yaml)
 *
 * Format: SUPLA_ZIGBEE: { partitions: [zigbee_zczr_4mb, zigbee_zczr_8mb_ota] } — nazwy tabel z sekcji PARTITIONS;
 * brak pola = opcja dostępna z każdą pamięcią. Gdy żadna opcja w builder.yaml nie ma tego pola, obowiązują reguły
 * domyślne (DEFAULTS) — do czasu, aż pole pojawi się w firmware.
 *
 * @author Goral64
 */

namespace App\Firmware;

use arduino_cli\PartitionDeclarations;

use function array_filter;
use function array_values;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;

final class PartitionRules
{
    public const FIELD = 'partitions';

    /** Reguły, gdy builder.yaml nie ma jeszcze pola „partitions” w żadnej opcji */
    public const DEFAULTS = [
        'SUPLA_ZIGBEE' => ['zigbee_zczr_4mb', 'zigbee_zczr_8mb_ota'],
    ];

    /**
     * @param array<string, list<string>> $rules opcja => nazwy tabel partycji firmware
     */
    public function __construct(private readonly array $rules = []) {}

    /**
     * Reguły z sekcji opcji builder.yaml (bez sekcji BOARDS i PARTITIONS).
     *
     * @param array<mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        $rules = [];
        $declared = false;
        foreach ($config as $content) {
            if (!is_array($content)) {
                continue;
            }
            foreach ($content as $option => $data) {
                if (!is_array($data) || !isset($data[self::FIELD])) {
                    continue;
                }
                $declared = true;
                $files = self::files($data[self::FIELD]);
                if ($files !== []) {
                    $rules[(string) $option] = $files;
                }
            }
        }

        return new self($declared ? $rules : self::DEFAULTS);
    }

    /**
     * @return list<string>
     */
    private static function files(mixed $list): array
    {
        $files = [];
        foreach (is_array($list) ? $list : [] as $file) {
            if (is_string($file) && preg_match('/^[A-Za-z0-9_-]+$/', $file) === 1) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * Czy opcja jest dostępna z pamięcią FLASH (identyfikator pozycji listy albo pełny FQBN zamówienia).
     */
    public function allows(string $option, string $flashSize): bool
    {
        $rule = $this->rules[$option] ?? null;

        return $rule === null || in_array(PartitionDeclarations::fileFromFlashSize($flashSize), $rule, true);
    }

    /**
     * @param array<mixed> $options
     * @return list<string> opcje niedostępne z pamięcią FLASH
     */
    public function unsupported(array $options, string $flashSize): array
    {
        return array_values(array_filter(
            $options,
            fn($option): bool => is_string($option) && !$this->allows($option, $flashSize),
        ));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return $this->rules;
    }
}
