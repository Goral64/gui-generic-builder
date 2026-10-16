<?php

/**
 * GUI-Generic Builder
 * VersionDirectory.php — katalog wersji firmware na dysku ([test/]bv<wersja>/gv<wersja>/<język>/<hash>)
 * Dawny kod (2025) zapisywał część zamówień bez języka: katalog bv…/gv…/<hash>, ścieżka w zamówieniu bv…/gv…//<hash>.
 * Źródło danych dla pełnej synchronizacji pliki → baza: skąd wersja, jaki ma wynik kompilacji.
 * @author Goral64
 */

namespace App\DataSync;

use App\Sources\OrderPath;

use function basename;
use function dirname;
use function file_exists;
use function filemtime;
use function glob;
use function is_dir;
use function preg_match;
use function strlen;
use function substr;

final class VersionDirectory
{
    public const STATUS_READY = 'ready';

    public const STATUS_ERROR = 'error';

    public const STATUS_OUTDATED = 'outdated';

    /** Plik firmware, którego obecność oznacza udaną kompilację */
    public const FIRMWARE_FILE = 'GUI-Generic.ino.bin';

    private function __construct(
        public readonly string $path,
        public readonly string $hash,
        public readonly string $builderVer,
        public readonly string $guiVer,
        public readonly string $lang,
        public readonly bool $testMode,
    ) {}

    /**
     * Rozpoznaje ścieżkę wersji względem katalogu danych. Zwraca null, gdy ścieżka nie jest katalogiem wersji.
     */
    public static function fromPath(string $path): ?self
    {
        $orderPath = OrderPath::parse($path);
        if ($orderPath === null) {
            return null;
        }
        $testMode = $orderPath->mode->isTest();
        [$bv, $gv, $lang, $hash] = [$orderPath->bv, $orderPath->gv, $orderPath->lang, $orderPath->hash];
        if (preg_match('/^[0-9a-f]{32}$/', $hash) !== 1
            || preg_match('/^bv[^\/]+$/', $bv) !== 1
            || preg_match('/^gv[^\/]+$/', $gv) !== 1
            || preg_match('/^([a-z]{2})?$/', $lang) !== 1
        ) {
            return null;
        }

        return new self(
            $path,
            $hash,
            substr($bv, 2, 40),
            substr($gv, 2, 40),
            substr($lang, 0, 10),
            $testMode,
        );
    }

    /**
     * Wszystkie katalogi wersji w katalogu danych (tryb główny i /test).
     * Katalogi o innym kształcie (np. hash albo wersja w miejscu języka) trafiają do $rejected.
     *
     * @param list<string> $rejected
     *
     * @return list<self>
     */
    public static function scan(string $dataDir, array &$rejected = []): array
    {
        $found = [];
        foreach (['', 'test/'] as $prefix) {
            // Katalogi bez języka — ścieżka jak w zamówieniu i symlinku (bv…/gv…//<hash>)
            foreach (glob($dataDir . '/' . $prefix . 'bv*/gv*/*', GLOB_ONLYDIR) ?: [] as $dir) {
                if (preg_match('/^[0-9a-f]{32}$/', basename($dir)) === 1) {
                    $version = self::fromPath(substr(dirname($dir), strlen($dataDir) + 1) . '//' . basename($dir));
                    if ($version !== null) {
                        $found[] = $version;
                    }
                }
            }
            foreach (glob($dataDir . '/' . $prefix . 'bv*/gv*/*/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $path = substr($dir, strlen($dataDir) + 1);
                $version = self::fromPath($path);
                if ($version !== null) {
                    $found[] = $version;
                } else {
                    $rejected[] = $path;
                }
            }
        }

        return $found;
    }

    /**
     * Wynik kompilacji wynikający z plików: błąd, gotowa albo usunięta (brak firmware i logu błędu).
     * Wersji w kolejce ta metoda nie rozpoznaje — to rola CompileQueue.
     */
    public function status(string $dataDir): string
    {
        $dir = $dataDir . '/' . $this->path;

        return match (true) {
            file_exists($dir . '/error.log') => self::STATUS_ERROR,
            file_exists($dir . '/' . self::FIRMWARE_FILE) => self::STATUS_READY,
            default => self::STATUS_OUTDATED,
        };
    }

    /**
     * Czas powstania wersji przybliżony czasem modyfikacji skryptu kompilacji (albo katalogu).
     */
    public function createdAt(string $dataDir): int
    {
        $dir = $dataDir . '/' . $this->path;
        foreach ([$dir . '/cmd.sh', $dir] as $file) {
            if (is_dir($file) || file_exists($file)) {
                $time = filemtime($file);
                if ($time !== false) {
                    return $time;
                }
            }
        }

        return 0;
    }
}
