<?php

/**
 * GUI-Generic Builder
 * OrderStore.php — zapis zamówienia w bazie i liczniki (kompilacje, pobrania, instalacje)
 *
 * Repozytoria są opcjonalne: zamówienie odtworzone z zapisu działa bez nich, dopóki ich nie dostanie —
 * wtedy zapis i liczniki są pomijane.
 *
 * @author Goral64
 */

declare(strict_types=1);

namespace App\Firmware;

use App\Entity\FirmwareBuild;
use App\Entity\FirmwareBuildVersion;
use App\Repository\CounterRepository;
use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Sources\OrderPath;
use arduino_cli\Build;
use Config\Languages;

use function defined;
use function dirname;
use function str_starts_with;
use function strlen;
use function substr;

use const BUILDER_PATH_VERSION;
use const DATA_DIR;
use const GUI_VERSION;

final class OrderStore
{
    public function __construct(
        private readonly ?FirmwareBuildRepository $builds = null,
        private readonly ?FirmwareBuildVersionRepository $versions = null,
        private readonly ?CounterRepository $counters = null,
    ) {}

    /** Czy zamówienia trafiają do bazy (bez niej zostaje dawny plik metas/) */
    public function hasDatabase(): bool
    {
        return $this->builds !== null;
    }

    /**
     * Zapisuje zamówienie zlecone do kompilacji: wiersz zamówienia i wpis wersji ze statusem „wait”.
     *
     * @param string $hash        GUID zamówienia (bez łączników)
     * @param string $serialized  zapis obiektu zamówienia
     * @param string $buildSource źródło zlecenia (App\Monitoring\BuildSource)
     */
    public function save(Build $order, string $hash, string $serialized, string $buildSource): void
    {
        if ($this->builds === null) {
            return;
        }
        $builderVer = defined('BUILDER_PATH_VERSION') ? BUILDER_PATH_VERSION : '';
        $guiVer     = defined('GUI_VERSION') ? GUI_VERSION : '';
        // Język ze ścieżki wersji (dawne zamówienia przy rekompilacji zachowują swój segment języka)
        $lang       = OrderPath::parse($order->getOptionsHash())->lang ?? Languages::firmwareLanguage();

        // Jeden wiersz na zestaw opcji firmware
        $existing = $this->builds->findByHash($hash);
        $entity = $existing ?? new FirmwareBuild();
        $entity->setHash($hash)
            ->setHashUrl($order->getOptionsHash())
            ->setStatus('wait')
            ->setBuilderVer($builderVer)
            ->setGuiVer($guiVer)
            ->setLang($lang)
            ->setMode($order->getMode())
            ->setBoard($order->getBoard())
            ->setBoardModel($order->getBoardModel())
            ->setBoardName($order->getBoardName())
            ->setBoardVersion($order->getBoardVersion())
            ->setJsonBoard($order->getJsonBoard())
            ->setJsonDefinition($order->getJsonDefinition())
            ->setFlashSize($order->getFlashSize())
            ->setFcpu($order->getFCPU())
            ->setFlags($order->getFlags())
            ->setConfigOption($order->getConfigOption())
            ->setTestMode($order->isTestMode())
            ->setOptions($order->getOptions())
            ->setSerializedBuild($serialized);
        if ($existing === null) {
            // Nowe zamówienie: wiersza nie ma jeszcze w bazie, więc UPDATE licznika niczego by nie zmienił
            $entity->incrementCompilations();
        }
        $this->builds->save($entity, false);
        if ($existing !== null) {
            // Istniejące zamówienie: atomowy UPDATE — bezpieczny przy równoległych zamówieniach
            $this->builds->incrementCompilations($hash);
        }

        // Wpis wersji — jeden na (hash, builder_ver, gui_ver, lang, test_mode)
        if ($this->versions !== null) {
            $version = $this->versions->findByHashAndVersion(
                $hash,
                $builderVer,
                $guiVer,
                $lang,
                $order->isTestMode(),
            ) ?? new FirmwareBuildVersion();
            $version->setHash($hash)
                ->setBuild($entity)
                ->setBuilderVer($builderVer)
                ->setGuiVer($guiVer)
                ->setLang($lang)
                ->setTestMode($order->isTestMode())
                ->setPath($order->getOptionsHash())
                ->setStatus('wait')
                ->setBuildSource($buildSource)
                // Nowa kompilacja tej samej kombinacji — dane poprzedniego przebiegu są nieaktualne
                ->setErrorLog(null)
                ->setErrorSignature(null)
                ->setStatusLog(null)
                ->setBuildScript(null);
            $this->versions->save($version, false);
        }

        $this->builds->flush();
    }

    /**
     * Oznacza zamówienie jako nieprawidłowe — kompilacja nigdy się nie uda, więc nie wraca do kolejki.
     */
    public function markInvalid(string $hash): void
    {
        if ($this->builds === null) {
            return;
        }
        $entity = $this->builds->findByHash($hash);
        if ($entity === null) {
            return;
        }
        $entity->setStatus(Build::STATUS_INVALID);
        $this->builds->save($entity);
    }

    /**
     * Liczniki wydania pliku firmware: ogólne (counters) oraz zamówienia i wersji, z której pochodzi plik.
     * Pobranie ręczne (?firmware=) zwiększa „downloads”, instalacja (?binaries= — OTA i ESP Web Tools) także
     * „installs”. Wersja wynika ze ścieżki wydanego pliku (katalog wersji względem DATA_DIR).
     */
    public function countDownload(string $hash, string $filePath, bool $install): void
    {
        $this->incrementCounter('downloaded');
        if ($install) {
            $this->incrementCounter('installed');
        }
        if ($this->builds === null || $this->builds->findByHash($hash) === null) {
            return;
        }
        $this->builds->incrementDownloads($hash);
        if ($install) {
            $this->builds->incrementInstalls($hash);
        }
        $dir = dirname($filePath);
        if ($this->versions === null || !str_starts_with($dir, DATA_DIR . '/')) {
            return;
        }
        $versionPath = substr($dir, strlen(DATA_DIR) + 1);
        $this->versions->incrementDownloads($versionPath);
        if ($install) {
            $this->versions->incrementInstalls($versionPath);
        }
    }

    /**
     * Licznik statystyk (generated, downloaded, installed) — wyłącznie w tabeli counters.
     */
    public function incrementCounter(string $name): void
    {
        $this->counters?->increment($name);
    }
}
