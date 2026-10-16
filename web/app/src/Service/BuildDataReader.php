<?php

/**
 * GUI-Generic Builder
 * BuildDataReader.php — odczyt danych kompilacji zapisywanych jako pliki w katalogu wersji
 * (error.log, status.log, cmd.sh). To dane, nie pliki do pobrania: trafiają do bazy tuż po kompilacji,
 * a po zapisie w bazie są usuwane z dysku (P3). Dawne zamówienia mają katalog wersji także pod symlinks/<hash>.
 * @author Goral64
 */

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function file_exists;
use function file_get_contents;
use function in_array;

class BuildDataReader
{
    public const ERROR_LOG = 'error.log';

    public const STATUS_LOG = 'status.log';

    public const BUILD_SCRIPT = 'cmd.sh';

    /** Pliki z danymi kompilacji — przechowywane w bazie, panel pokazuje ich treść zamiast udostępniać do pobrania */
    public const DATA_FILES = [self::ERROR_LOG, self::STATUS_LOG, self::BUILD_SCRIPT];

    public function __construct(
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    public static function isDataFile(string $name): bool
    {
        return in_array($name, self::DATA_FILES, true);
    }

    /**
     * Plik danych kompilacji danego hasha — z katalogu wersji zamówienia (hash_url); symlink tylko dla dawnych
     * zamówień bez hash_url. Od P5 symlinki nie nadążają za nowymi kompilacjami, więc nie mogą mieć pierwszeństwa.
     */
    public function forBuild(string $hash, string $hashUrl, string $file = self::ERROR_LOG): ?string
    {
        return $hashUrl !== ''
            ? $this->forPath($hashUrl, $file)
            : $this->read($this->dataDir . '/symlinks/' . $hash . '/' . $file);
    }

    /**
     * Plik danych z katalogu wersji (ścieżka względem katalogu danych).
     */
    public function forPath(string $path, string $file = self::ERROR_LOG): ?string
    {
        return $path === '' ? null : $this->read($this->dataDir . '/' . $path . '/' . $file);
    }

    private function read(string $file): ?string
    {
        if (!file_exists($file)) {
            return null;
        }
        $content = file_get_contents($file);

        return $content === false ? null : $content;
    }
}
