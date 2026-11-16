<?php

/**
 * GUI-Generic Builder
 * Soc.php — identyfikatory układów zgodne z polem „soc” w builder.json (esp8266, esp32c3 …)
 *
 * @author Goral64
 */

namespace App\Firmware;

use function count;
use function explode;
use function preg_match;
use function str_replace;
use function strtolower;
use function strtoupper;

final class Soc
{
    /** Identyfikator => nazwa dla użytkownika; esp32c5 na zapas (firmware go obsługuje, builder jeszcze nie) */
    public const LABELS = [
        'esp8266' => 'ESP8266',
        'esp8285' => 'ESP8285',
        'esp32' => 'ESP32',
        'esp32c3' => 'ESP32-C3',
        'esp32c5' => 'ESP32-C5',
        'esp32c6' => 'ESP32-C6',
        'esp32s2' => 'ESP32-S2',
        'esp32s3' => 'ESP32-S3',
    ];

    /** Płytki z FQBN, których nazwa nie jest nazwą układu */
    private const BOARDS = ['generic' => 'esp8266', 'd32' => 'esp32'];

    /**
     * Układ płytki: FQBN (także z opcjami, np. esp32:esp32:esp32c3:PartitionScheme=…) albo etykieta CPU („ESP32-C3”).
     * Pusty wynik = układ nieznany; wtedy żadna opcja nie jest blokowana.
     */
    public static function of(string $boardOrCpu): string
    {
        $parts = explode(':', $boardOrCpu);
        $id = count($parts) >= 3 ? $parts[2] : str_replace('-', '', strtolower($boardOrCpu));
        $id = self::BOARDS[$id] ?? $id;

        // Nowe układy rodziny ESP32 (C5, H2, P4…) bez zmian w kodzie — nazwa według reguły esp32<litera><cyfra>
        return isset(self::LABELS[$id]) || preg_match('/^esp32[a-z]\d+$/', $id) === 1 ? $id : '';
    }

    public static function label(string $soc): string
    {
        $match = [];
        if (!isset(self::LABELS[$soc]) && preg_match('/^esp32([a-z]\d+)$/', $soc, $match) === 1) {
            return 'ESP32-' . strtoupper($match[1]);
        }

        return self::LABELS[$soc] ?? $soc;
    }
}
