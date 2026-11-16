<?php

/**
 * GUI-Generic Builder
 * OrderVersions.php — wersje zamówienia: ścieżki katalogów wersji i dane kompilacji (skrypt, dzienniki, status)
 *
 * Zamówienie ma jedną wersję na każdą parę wersji buildera i firmware: katalog [tryb/]bv…/gv…/<język>/<hash>
 * w katalogu danych i wpis w bazie. Bez repozytorium (zamówienie odtworzone z zapisu) zostają odczyty z dysku.
 *
 * @author Goral64
 */

declare(strict_types=1);

namespace App\Firmware;

use App\DataSync\VersionDirectory;
use App\Repository\FirmwareBuildVersionRepository;
use App\Service\BuildDataReader;

use function file_exists;
use function file_get_contents;
use function implode;
use function in_array;
use function is_file;
use function readlink;
use function str_replace;

use const BUILDER_PATH_VERSION;
use const DATA_DIR;
use const GUI_VERSION;

final class OrderVersions
{
    public function __construct(
        private readonly ?FirmwareBuildVersionRepository $versions = null,
    ) {}

    /**
     * Ścieżka wersji (względem DATA_DIR), na którą wskazuje symlink zamówienia — ostatnia zakończona kompilacja.
     * Tylko odczyt zapasowy (zamówienia bez wpisów wersji w bazie); skrypt kompilacji nie tworzy już symlinków.
     */
    public function linkedPath(string $hash): string
    {
        $target = @readlink(DATA_DIR . '/symlinks/' . $hash);

        return $target === false ? '' : str_replace(DATA_DIR . '/', '', $target);
    }

    /**
     * Bieżąca wersja zamówienia — ta do pobrania: najnowsza „ready” w bazie z plikiem firmware na dysku,
     * a zapasowo cel symlinks/<hash>. Ścieżka względem DATA_DIR albo '' (nie ma czego pobrać).
     */
    public function currentPath(string $hash): string
    {
        foreach ($this->versions?->findPathsForHash($hash) ?? [] as $row) {
            if ($row['status'] === 'ready' && is_file(DATA_DIR . '/' . $row['path'] . '/GUI-Generic.ino.bin')) {
                return $row['path'];
            }
        }
        $linked = $this->linkedPath($hash);

        return $linked !== '' && is_file(DATA_DIR . '/' . $linked . '/GUI-Generic.ino.bin') ? $linked : '';
    }

    /**
     * Ostatnia zakończona kompilacja zamówienia (gotowa albo z błędem) — do podglądu błędu. Zapasowo symlink.
     */
    public function finishedPath(string $hash): string
    {
        foreach ($this->versions?->findPathsForHash($hash) ?? [] as $row) {
            if (in_array($row['status'], ['ready', 'error'], true)) {
                return $row['path'];
            }
        }

        return $this->linkedPath($hash);
    }

    /**
     * Wersja GUI z ścieżki wersji ([test/]bv…/gv<wersja>/<język>/<hash>), '' gdy ścieżka pusta lub nieznana.
     */
    public static function guiVersionOf(string $versionPath): string
    {
        return $versionPath === '' ? '' : (VersionDirectory::fromPath($versionPath)->guiVer ?? '');
    }

    /**
     * Czy ścieżka wersji odpowiada bieżącym wersjom buildera z builder.json (bv) i firmware (gv) — inaczej
     * firmware trzeba skompilować od nowa.
     */
    public static function isCurrent(string $versionPath): bool
    {
        $dir = $versionPath === '' ? null : VersionDirectory::fromPath($versionPath);

        return $dir !== null && $dir->builderVer === BUILDER_PATH_VERSION && $dir->guiVer === GUI_VERSION;
    }

    /**
     * Ścieżka nowej wersji zamówienia dla bieżącego GUI. Pusty język (dawne zamówienia bv…/gv…//<hash> z 2025 r.,
     * wszystkie polskie — bez flagi UI_LANGUAGE) zastępuje „pl”, zamiast przenosić „//” do kolejnych wersji.
     */
    public static function newPath(Hash $hashFile, string $hash): string
    {
        return ($hashFile->test ? $hashFile->test . '/' : '') . implode(
            '/',
            ['bv' . BUILDER_PATH_VERSION, 'gv' . GUI_VERSION, $hashFile->lang !== '' ? $hashFile->lang : 'pl', $hash],
        );
    }

    /**
     * Status i dane kompilacji wersji z bazy (null: brak repozytorium albo wpisu).
     *
     * @return array{status: string, errorLog: ?string, statusLog: ?string, buildScript: ?string}|null
     */
    public function data(string $versionPath): ?array
    {
        return $versionPath === '' ? null : $this->versions?->findBuildData($versionPath);
    }

    /**
     * Dane kompilacji (cmd.sh, status.log, error.log): najpierw baza, potem plik w katalogu wersji.
     * Po zapisie w bazie app:build:set-status usuwa pliki — na dysku zostają tylko pliki firmware.
     */
    public function buildData(string $versionPath, string $file): ?string
    {
        $data = $this->data($versionPath);
        $value = match ($file) {
            BuildDataReader::BUILD_SCRIPT => $data['buildScript'] ?? null,
            BuildDataReader::STATUS_LOG => $data['statusLog'] ?? null,
            default => $data['errorLog'] ?? null,
        };
        if ($value !== null || $versionPath === '') {
            return $value;
        }
        $path = DATA_DIR . '/' . $versionPath . '/' . $file;

        return file_exists($path) ? (string) file_get_contents($path) : null;
    }

    /**
     * Czy kompilacja wersji zakończyła się błędem: status w bazie albo (starsze kompilacje) error.log na dysku.
     */
    public function hasBuildError(string $versionPath): bool
    {
        if ($versionPath === '') {
            return false;
        }

        return ($this->data($versionPath)['status'] ?? null) === 'error'
            || file_exists(DATA_DIR . '/' . $versionPath . '/' . BuildDataReader::ERROR_LOG);
    }
}
