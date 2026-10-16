<?php

/**
 * GUI-Generic Builder
 * BuildFiles.php — pliki firmware w katalogu wersji (bin, gz…)
 * Panel pokazuje je z rozmiarami i pozwala pobrać bez zwiększania liczników pobrań.
 * Dane kompilacji (error.log, status.log, cmd.sh) nie są plikami do pobrania — panel pokazuje ich treść z bazy.
 * @author Goral64
 */

namespace App\Monitoring;

use App\Service\BuildDataReader;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function basename;
use function filemtime;
use function filesize;
use function is_dir;
use function is_file;
use function realpath;
use function scandir;
use function str_starts_with;

use const DIRECTORY_SEPARATOR;

final class BuildFiles
{
    public function __construct(
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    /**
     * Pliki katalogu wersji (bez podkatalogów), alfabetycznie.
     *
     * @return list<array{name: string, size: int, modifiedAt: int}>
     */
    public function list(string $versionPath): array
    {
        $dir = $this->directory($versionPath);
        if ($dir === null) {
            return [];
        }

        $files = [];
        foreach (scandir($dir) ?: [] as $name) {
            $path = $dir . DIRECTORY_SEPARATOR . $name;
            if ($name === '.' || $name === '..' || !is_file($path) || BuildDataReader::isDataFile($name)) {
                continue;
            }
            $files[] = [
                'name' => $name,
                'size' => (int) filesize($path),
                'modifiedAt' => (int) filemtime($path),
            ];
        }

        return $files;
    }

    /**
     * Pełna ścieżka pliku do pobrania albo null, gdy nazwa wskazuje poza katalog wersji
     * lub plik nie istnieje. Przyjmowana jest wyłącznie sama nazwa pliku.
     */
    public function path(string $versionPath, string $fileName): ?string
    {
        $dir = $this->directory($versionPath);
        if ($dir === null || $fileName === '' || basename($fileName) !== $fileName || BuildDataReader::isDataFile($fileName)) {
            return null;
        }
        $file = realpath($dir . DIRECTORY_SEPARATOR . $fileName);
        if ($file === false || !is_file($file) || !str_starts_with($file, $dir . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $file;
    }

    /**
     * Katalog wersji — tylko wewnątrz katalogu danych.
     */
    private function directory(string $versionPath): ?string
    {
        if ($versionPath === '') {
            return null;
        }
        $base = realpath($this->dataDir);
        $dir = realpath($this->dataDir . DIRECTORY_SEPARATOR . $versionPath);
        if ($base === false || $dir === false || !is_dir($dir) || !str_starts_with($dir, $base . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $dir;
    }
}
