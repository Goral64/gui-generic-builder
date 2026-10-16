<?php

/**
 * GUI-Generic Builder
 * FirmwareRequest.php — kontrola parametrów publicznych adresów firmware (?firmware=, ?manifest=, ?binaries=…)
 * Hash zamówienia to zawsze 32 znaki szesnastkowe; plik w ?binaries= to tylko nazwa w katalogu wersji,
 * a ścieżka po rozwinięciu (także przez symlinks/) musi leżeć w katalogu danych — bez tego „../” pozwalało
 * pobrać dowolny plik z kontenera.
 * @author Goral64
 */

namespace App\Security;

use function is_file;
use function is_string;
use function preg_match;
use function realpath;
use function str_starts_with;

final class FirmwareRequest
{
    public static function isHash(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{32}$/', $value) === 1;
    }

    /**
     * Rozbiór ?binaries=<hash>/<plik>: hash zamówienia i sama nazwa pliku (bez katalogów), albo null.
     *
     * @return array{hash: string, file: string}|null
     */
    public static function parseBinary(mixed $value): ?array
    {
        if (!is_string($value) || preg_match('#^([0-9a-f]{32})/([A-Za-z0-9][A-Za-z0-9._-]*)$#', $value, $m) !== 1) {
            return null;
        }

        return ['hash' => $m[1], 'file' => $m[2]];
    }

    /**
     * Istniejący plik, którego ścieżka po rozwinięciu (także przez symlinki) leży w katalogu danych, albo null.
     */
    public static function fileInDataDir(string $dataDir, string $path): ?string
    {
        $real = realpath($path);
        $root = realpath($dataDir);
        if ($real === false || $root === false || !str_starts_with($real, $root . '/') || !is_file($real)) {
            return null;
        }

        return $real;
    }
}
