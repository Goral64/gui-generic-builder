<?php

/**
 * GUI-Generic Builder
 * SuplaDeviceVersion.php — wersja biblioteki SuplaDevice w źródłach GUI-Generic
 *
 * Źródło: SUPLA_SHORT_VERSION z lib/<SuplaDevice|supla-device>/src/supla/version.h — tę wersję
 * zgłasza urządzenie z wgranym firmware (bez dopisku „-dev”).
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
     */
    public static function fromSourceDir(string $sourceDir): ?string
    {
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
