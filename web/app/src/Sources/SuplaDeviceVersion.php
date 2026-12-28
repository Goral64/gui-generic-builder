<?php

/**
 * GUI-Generic Builder
 * SuplaDeviceVersion.php — wersja biblioteki SuplaDevice w źródłach GUI-Generic
 *
 * Źródło: SUPLA_SHORT_VERSION z lib/<SuplaDevice|supla-device>/src/supla/version.h — tę wersję
 * zgłasza urządzenie z wgranym firmware (bez dopisku „-dev”). GUI-Generic NX może mieć osobną bibliotekę
 * dla ESP32 (lib/supla-device-esp32); lib/supla-device jest wtedy tylko dla ESP8266/ESP8285.
 *
 * @author Goral64
 */

namespace App\Sources;

use function file_get_contents;
use function glob;
use function is_file;
use function preg_match;

final class SuplaDeviceVersion
{
    private const VERSION_FILE = '/src/supla/version.h';
    private const PATTERN = '/^\s*#define\s+SUPLA_SHORT_VERSION\s+"([^"]+)"/m';

    /**
     * @param string $sourceDir katalog repozytorium GUI-Generic (np. app_data/github/gg)
     * @param string|null $soc układ płytki (App\Firmware\Soc); null — przy osobnych bibliotekach opis obu wersji
     */
    public static function fromSourceDir(string $sourceDir, ?string $soc = null): ?string
    {
        $esp8266 = $sourceDir . '/lib/supla-device' . self::VERSION_FILE;
        $esp32 = $sourceDir . '/lib/supla-device-esp32' . self::VERSION_FILE;
        if (is_file($esp8266) && is_file($esp32)) {
            if ($soc === null) {
                return 'ESP8266/ESP8285 ' . (self::fromFile($esp8266) ?? '?') . ', ESP32 ' . (self::fromFile($esp32) ?? '?');
            }
            if ($soc === 'esp8266' || $soc === 'esp8285') {
                return self::fromFile($esp8266);
            }

            return str_starts_with($soc, 'esp32') ? self::fromFile($esp32) : null;
        }

        foreach (glob($sourceDir . '/lib/*' . self::VERSION_FILE) ?: [] as $file) {
            $version = self::fromFile($file);
            if ($version !== null) {
                return $version;
            }
        }

        return null;
    }

    public static function fromFile(string $file): ?string
    {
        if (!is_file($file)) {
            return null;
        }

        return preg_match(self::PATTERN, (string) file_get_contents($file), $match) === 1 ? $match[1] : null;
    }
}
