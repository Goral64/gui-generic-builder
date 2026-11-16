<?php

namespace App\Firmware;

use arduino_cli\Build;
use App\Entity\FirmwareBuild;
use App\Entity\FirmwareBuildVersion;
use App\Repository\FirmwareBuildRepository;
use App\Sources\OrderPath;

use function file_exists;
use function file_get_contents;
use function filemtime;
use function is_link;
use function readlink;
use function sprintf;
use function str_replace;
use function unserialize;

use const DATA_DIR;

class Hash
{
    public string $bv = '';
    public string $gv = '';
    public string $lang = '';
    public string $symlink = '';
    public string $test = '';
    public ?Build $build = null;
    // Czas ostatniego zlecenia zamówienia (najnowsza wersja w bazie, dawniej czas modyfikacji pliku metas/)
    public ?int $generatedAt = null;

    // Statyczne repozytorium — ustawiane przez Build::__construct() z DI
    private static ?FirmwareBuildRepository $repository = null;

    private function __construct() {}

    public static function setRepository(FirmwareBuildRepository $repository): void
    {
        self::$repository = $repository;
    }

    private function setFromFilePatch(string $filePatch): void
    {
        // $test to prefiks trybu zamówienia (test, fork, fork-test; pusty dla trybu głównego)
        $path = OrderPath::parse($filePatch);
        if ($path !== null) {
            [$this->test, $this->bv, $this->gv, $this->lang, $this->symlink] = [$path->prefix, $path->bv, $path->gv, $path->lang, $path->hash];
        }
    }

    public static function getFromSymlink(string $symlinkPath): ?Hash
    {
        if (!is_link($symlinkPath)) {
            return null;
        }
        $filePatch = readlink($symlinkPath);
        if ($filePatch === false) {
            return null;
        }
        $filePatch = str_replace(DATA_DIR . "/", "", $filePatch);
        return self::getFromFilePatch($filePatch);
    }

    public static function getFromFilePatch(string $filePatch): Hash
    {
        $hash = new Hash();
        $hash->setFromFilePatch($filePatch);

        // Próbuj DB
        if (self::$repository !== null) {
            $entity = self::$repository->findByHash($hash->symlink);
            if ($entity !== null && $entity->getSerializedBuild() !== '') {
                $build = unserialize($entity->getSerializedBuild());
                if ($build instanceof Build) {
                    $hash->build = $build;
                }
                return $hash;
            }
        }

        // Fallback: plik metas/
        $metaFile = sprintf("%s%s", DATA_DIR, "/metas/$hash->symlink");
        if (file_exists($metaFile)) {
            $build = unserialize((string) file_get_contents($metaFile));
            if ($build instanceof Build) {
                $hash->build = $build;
            }
        }
        return $hash;
    }

    public static function getFromMetaFile(string $symlink): ?Hash
    {
        // Próbuj DB
        if (self::$repository !== null) {
            $entity = self::$repository->findByHash($symlink);
            if ($entity !== null && $entity->getSerializedBuild() !== '') {
                $build = unserialize($entity->getSerializedBuild());
                if (!$build instanceof Build) {
                    return null;
                }
                $hash = new Hash();
                $hash->build = $build;
                $hash->generatedAt = self::generatedAt($entity);
                $filePatch = $build->getOptionsHash();
                $hash->setFromFilePatch($filePatch);
                return $hash;
            }
        }

        // Fallback: plik metas/
        $metaFile = sprintf("%s%s", DATA_DIR, "/metas/$symlink");
        if (!file_exists($metaFile)) {
            return null;
        }
        $hash = new Hash();
        $build = unserialize((string) file_get_contents($metaFile));
        if (!$build instanceof Build) {
            return null;
        }
        $hash->build = $build;
        $hash->generatedAt = filemtime($metaFile) ?: null;
        $filePatch = $build->getOptionsHash();
        $hash->setFromFilePatch($filePatch);
        return $hash;
    }

    /**
     * Czas ostatniego zlecenia: utworzenie najnowszej wersji (wersje posortowane malejąco), a gdy brak — zamówienia.
     */
    private static function generatedAt(FirmwareBuild $entity): int
    {
        $latest = $entity->getVersions()->first();

        return ($latest instanceof FirmwareBuildVersion ? $latest->getCreatedAt() : $entity->getCreatedAt())->getTimestamp();
    }

    public static function getSymlinkFromPath(string $path): string
    {
        $hash = self::getFromSymlink($path);
        if ($hash === null) {
            return "";
        }
        return $hash->symlink;
    }
}
