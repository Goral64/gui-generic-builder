<?php

/**
 * GUI-Generic Builder
 * PioEnvironments.php — środowisko PlatformIO firmware dla układu płytki zamówienia
 *
 * Kompilacja przez PlatformIO rozszerza środowisko z platformio.ini źródeł (platforma, płytka, flagi rdzenia).
 * Płytka arduino-cli z zamówienia (np. esp32:esp32:d32) różni się od płytki środowiska (esp32dev) tylko wariantem
 * pinów — firmware bierze GPIO z konfiguracji, więc wystarcza ten sam układ.
 *
 * @author Goral64
 */

namespace App\Platformio;

use App\Sources\SourceMode;

use function preg_match;
use function preg_quote;
use function str_replace;

final class PioEnvironments
{
    /** Układ (identyfikator jak w polu „soc”) => środowisko w platformio.ini firmware */
    public const ENVIRONMENTS = [
        'esp8266' => 'GUI-Generic-NX-ESP8266',
        'esp8285' => 'GUI-Generic-NX-ESP8266',
        'esp32' => 'GUI-Generic-NX-ESP32',
        'esp32c3' => 'GUI-Generic-NX-ESP32C3',
        'esp32c5' => 'GUI-Generic-NX-ESP32C5',
        'esp32c6' => 'GUI-Generic-NX-ESP32C6-ZIGBEE-4MB',
        'esp32s2' => 'GUI-Generic-NX-ESP32S2',
        'esp32s3' => 'GUI-Generic-NX-ESP32S3',
    ];

    /**
     * Ustawienie włączające kompilację przez PlatformIO w trybie (compile.platformio_main, …_fork_test).
     */
    public static function settingKey(SourceMode $mode): string
    {
        return 'compile.platformio_' . str_replace('-', '_', $mode->value);
    }

    /**
     * Środowisko dla układu, o ile platformio.ini źródeł je zawiera; null — układ bez środowiska (kompilacja
     * zostaje przy arduino-cli).
     */
    public static function forSoc(string $soc, string $platformioIni): ?string
    {
        $environment = self::ENVIRONMENTS[$soc] ?? null;
        if ($environment === null) {
            return null;
        }

        return preg_match('/^\s*\[env:' . preg_quote($environment, '/') . '\]\s*$/m', $platformioIni) === 1 ? $environment : null;
    }
}
