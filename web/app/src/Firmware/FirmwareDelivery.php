<?php

/**
 * GUI-Generic Builder
 * FirmwareDelivery.php — wydawanie firmware: manifest ESP Web Tools, pliki do pobrania, odpowiedź na pytanie
 * urządzenia o aktualizację, dziennik błędu kompilacji
 *
 * Wydawana jest bieżąca wersja zamówienia (najnowsza gotowa z plikiem na dysku). Gdy powstała na starszym
 * firmware albo starszym builderze, pobranie i zapytanie urządzenia zlecają rekompilację zapisanego zamówienia.
 *
 * @author Goral64
 */

declare(strict_types=1);

namespace App\Firmware;

use App\Monitoring\BuildSource;
use App\Repository\CounterRepository;
use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Security\FirmwareRequest;
use App\Service\BuildDataReader;
use App\Sources\SourceMode;
use App\View\Fragments;
use ZipArchive;
use arduino_cli\BoardCatalog;
use arduino_cli\Build;

use function basename;
use function file_exists;
use function file_get_contents;
use function gzclose;
use function gzopen;
use function gzwrite;
use function hexdec;
use function in_array;
use function json_encode;
use function nl2br;
use function preg_match;
use function sprintf;
use function str_replace;
use function strtoupper;
use function trim;
use function unlink;

final class FirmwareDelivery
{
    public function __construct(
        private readonly ?FirmwareBuildRepository $builds = null,
        private readonly ?FirmwareBuildVersionRepository $versions = null,
        private readonly ?CounterRepository $counters = null,
    ) {}

    private function orderVersions(): OrderVersions
    {
        return new OrderVersions($this->versions);
    }

    public function error(string $hash = ''): string
    {
        if (empty($hash)) {
            return '';
        }
        $hash = str_replace('..', '', $hash);
        $log = $this->orderVersions()->buildData($this->orderVersions()->finishedPath($hash), BuildDataReader::ERROR_LOG);
        if ($log !== null) {
            // Log zawiera m.in. dane z zamówienia (definicję płytki) — wyświetlany jako tekst, nie HTML
            return Fragments::log($log);
        }
        return '';
    }

    public function update(string $hash = '', string $ver = ''): string
    {
        if (empty($hash) || empty($ver)) {
            return 'UNKNOWN';
        }
        // Tryb bez źródeł — urządzenie dostaje „brak aktualizacji” zamiast zlecenia kompilacji
        if (!SourceMode::current()->isReady(DATA_DIR)) {
            return 'NONE';
        }
        $hash = str_replace('..', '', $hash);
        $entity = $this->builds?->findByHash($hash);
        // Bieżąca (gotowa) wersja z bazy, zapasowo symlink — zamiast symlinks/<hash>
        $current = $this->orderVersions()->currentPath($hash);
        if ($current !== '' || file_exists(DATA_DIR . '/metas/' . $hash) || $entity !== null) {
            // Urządzenie zna tylko wersję firmware (G) — zmiana samego builder.json lub buildera nie jest dla niego
            // aktualizacją
            if (GUI_VERSION == $ver) {
                return 'NONE';
            } elseif (!OrderVersions::isCurrent($current)) {
                $hashFile = Hash::getFromMetaFile($hash);
                if ($hashFile !== null && $hashFile->build !== null) {
                    if ($hashFile->build->isInvalid()) {
                        return 'ERROR';
                    }
                    $optionsHash = OrderVersions::newPath($hashFile, $hash);
                    if ($this->orderVersions()->hasBuildError($optionsHash)) {
                        return 'ERROR';
                    }
                    if (file_exists(DATA_DIR . '/' . $optionsHash . '/GUI-Generic.ino.bin')) {
                        return 'READY';
                    }
                    if (!file_exists(DATA_DIR . '/' . str_replace('/', '_', $optionsHash) . '.sh') && !file_exists(
                        DATA_DIR . '/' . str_replace('/', '_', $optionsHash) . '.sh.run',
                    )) {
                        /** @var Build $prevBuild */
                        $prevBuild = $hashFile->build;
                        $prevBuild->injectRepositories($this->builds, $this->counters, $this->versions);
                        $prevBuild->setOptionsHash($optionsHash);
                        // Zamówienie przez PlatformIO, a tryb już go nie udostępnia — jak tryb bez źródeł
                        if ($prevBuild->platformioUnavailable()) {
                            return 'NONE';
                        }
                        $prevBuild->setBuildSource(BuildSource::DEVICE_UPDATE);
                        $prevBuild->enqueue();
                    }
                    return 'WAIT';
                } else {
                    return 'UNKNOWN';
                }
            } elseif ($this->orderVersions()->hasBuildError($current)) {
                return 'ERROR';
            } else {
                return 'READY';
            }
        } else {
            return 'UNKNOWN';
        }
    }

    public function manifest(string $hash = ''): ?string
    {
        if (empty($hash)) {
            return null;
        }
        $current = $this->orderVersions()->currentPath($hash);
        if ($current === '') {
            return null;
        }
        $dir = DATA_DIR . '/' . $current;
        $manifest = [
            'name' => 'GUI-Generic',
            'version' => 'GG v.' . OrderVersions::guiVersionOf($current),
            'new_install_prompt_erase' => true,
            'funding_url' => 'https://buycoffee.to/gui-generic-and-builder',
            'new_install_improv_wait_time' => 15,
            'builds' => [
                [
                    'chipFamily' => CPU::ESP8266,
                    'improv' => true,
                    'parts' => [['path' => '?binaries=' . $hash . '/GUI-Generic.ino.bin', 'offset' => 0]],
                ],
            ],
        ];
        if (file_exists($dir . '/GUI-Generic.merged.bin') || file_exists($dir . '/partitions.bin')) {
            $cmd = nl2br($this->orderVersions()->buildData($current, BuildDataReader::BUILD_SCRIPT) ?? '');
            // Rodzina układu dla ESP Web Tools (ESP32, ESP32-C3…) i adres bootloadera — z płytki zamówienia
            $matchBoard = [];
            $fqbn = preg_match('/-b ([a-z0-9_]+:[a-z0-9_]+:[a-z0-9_]+)/i', $cmd, $matchBoard) === 1 ? $matchBoard[1] : '';
            $socLabel = $fqbn !== '' ? Soc::label(BoardCatalog::current()->soc($fqbn)) : '';
            $mode = $socLabel !== '' ? $socLabel : 'ESP32';
            $manifest['name'] .= ' ' . $mode;
            $manifest['builds'][0]['chipFamily'] = $mode;
            if (file_exists($dir . '/GUI-Generic.merged.bin')) {
                $offset = 0;
                $manifest['builds'][0]['parts'][0] = [
                    'path' => '?binaries=' . $hash . '/GUI-Generic.merged.bin',
                    'offset' => $offset,
                ];
            } elseif (file_exists($dir . '/partitions.bin')) {
                $offset = $fqbn !== '' ? BoardCatalog::current()->bootloaderOffsetInt($fqbn) : (in_array($mode, [CPU::ESP32, CPU::ESP32S2]) ? 4096 : 0);
                $manifest['builds'][0]['parts'][0] = [
                    'path' => '?binaries=' . $hash . '/' . ESP32_BOOTLOADER . '.bin',
                    'offset' => $offset,
                ];
                $manifest['builds'][0]['parts'][1] = [
                    'path' => '?binaries=' . $hash . '/partitions.bin',
                    'offset' => 32768,
                ];
                $manifest['builds'][0]['parts'][2] = [
                    'path' => '?binaries=' . $hash . '/' . ESP32_BOOTAPP0 . '.bin',
                    'offset' => 57344,
                ];
                $manifest['builds'][0]['parts'][3] = [
                    'path' => '?binaries=' . $hash . '/GUI-Generic.ino.bin',
                    'offset' => 65536,
                ];
            }
        }
        return json_encode($manifest) ?: null;
    }

    /**
     * Plik z ?binaries=<hash>/<plik> (ESP Web Tools, OTA) — tylko nazwa pliku w katalogu wersji zamówienia.
     */
    public function binariesFilePath(string $hash): ?string
    {
        $request = FirmwareRequest::parseBinary($hash);
        $current = $request !== null ? $this->orderVersions()->currentPath($request['hash']) : '';
        if ($request === null || $current === '') {
            return null;
        }

        return FirmwareRequest::fileInDataDir(DATA_DIR, DATA_DIR . '/' . $current . '/' . $request['file']);
    }

    /**
     * Płytka ESP32 (FQBN esp32:…) ze skryptu kompilacji albo null dla ESP8266. Dawniej po fladze -DESP32
     * w build.extra_flags — od przeniesienia flag buildera do compiler.*.extra_flags skrypt jej nie zawiera.
     */
    private static function esp32Fqbn(string $cmd): ?string
    {
        $match = [];

        return preg_match('/-b (esp32:[a-z0-9_]+:[a-z0-9_]+)/i', $cmd, $match) === 1 ? $match[1] : null;
    }

    /**
     * Oznaczenie układu w nazwie pliku (.ESP32, .ESP32C6…) z płytki zamówienia; pusty dla ESP8266.
     */
    private static function esp32FileTag(string $cmd): string
    {
        $fqbn = self::esp32Fqbn($cmd);
        if ($fqbn === null) {
            return '';
        }
        $soc = Soc::of($fqbn);

        return '.' . strtoupper($soc !== '' ? $soc : CPU::ESP32);
    }

    /**
     * Paczka zip firmware ESP32: aplikacja, partycje, bootloader, boot_app0 i README.txt z adresami wgrania.
     * Paczka bez README.txt albo z inną treścią (utworzona przed poprawką) jest tworzona od nowa.
     */
    private function makeEsp32Zip(string $dir, string $zipFile, string $binName, string $cmd): void
    {
        $readme = self::esp32Readme($cmd, $binName);
        if (file_exists($zipFile)) {
            $existing = new ZipArchive();
            $current = false;
            if ($existing->open($zipFile) === true) {
                $current = $existing->getFromName('README.txt') === $readme;
                $existing->close();
            }
            if ($current) {
                return;
            }
            unlink($zipFile);
        }
        $zip = new ZipArchive();
        $zip->open($zipFile, ZipArchive::CREATE);
        $zip->addFile($dir . '/GUI-Generic.ino.bin', $binName);
        $zip->addFile($dir . '/partitions.bin', 'partitions.bin');
        $zip->addFile($dir . '/' . ESP32_BOOTLOADER . '.bin', ESP32_BOOTLOADER . '.bin');
        $zip->addFile($dir . '/' . ESP32_BOOTAPP0 . '.bin', ESP32_BOOTAPP0 . '.bin');
        $zip->addFromString('README.txt', $readme);
        $zip->close();
    }

    /**
     * Treść README.txt paczki ESP32. Adres bootloadera i rozmiar pamięci z polecenia merge_bin skryptu
     * kompilacji (te same, z którymi sklejany jest merged.bin), zapasowo z katalogu płytek i 4 MB.
     */
    private static function esp32Readme(string $cmd, string $binName): string
    {
        $flashMb = 4;
        $fqbn = self::esp32Fqbn($cmd) ?? '';
        $bootloader = $fqbn !== '' ? BoardCatalog::current()->bootloaderOffset($fqbn) : '0x1000';
        $match = [];
        if (preg_match('/merge_bin .*?--flash_size (\d+)MB (0x[0-9a-f]+) /i', $cmd, $match) === 1) {
            $flashMb = (int) $match[1];
            $bootloader = $match[2];
        }
        $address = static fn(string $hex): string => sprintf('0x%05x', hexdec($hex));

        return 'Initial parameters for "ESP Flash Download Tool":
SPI SPEED: 40MHz | 80MHz
SPI MODE: DIO
BAUDRATE: 115200 | 921600
FLASH SIZE: ' . ($flashMb * 8) . 'Mbit(' . $flashMb . 'MByte)

File download to address:
' . $address($bootloader) . ': ' . ESP32_BOOTLOADER . '.bin
0x08000: partitions.bin
0x0e000: ' . ESP32_BOOTAPP0 . '.bin
0x10000: ' . $binName . '

--
Generated by GUI-Generic NX Builder: https://gui-generic-builder-new.supla.io/
';
    }

    /**
     * Przygotowuje firmware do pobrania: tworzy .gz/.zip jeśli potrzeba, zwraca dane pliku.
     * Zwraca null jeśli plik nie istnieje lub hash nieprawidłowy.
     *
     * @return array{path: string, filename: string, content_type: string}|null
     */
    public function prepareDownload(string $hash, string $type = ''): ?array
    {
        if (empty($hash)) {
            return null;
        }
        $hash = str_replace('..', '', $hash);
        // Bieżąca (gotowa) wersja z bazy, zapasowo symlink — zamiast symlinks/<hash>
        $current = $this->orderVersions()->currentPath($hash);
        if ($current === '') {
            return null;
        }
        $dir = DATA_DIR . '/' . $current;
        if (!OrderVersions::isCurrent($current)) {
            // Pobranie starszej wersji zleca rekompilację na bieżącą wersję GUI; teraz wydawana jest dotychczasowa
            $hashFile = Hash::getFromMetaFile($hash);
            $prevBuild = $hashFile?->build;
            if ($hashFile !== null && $prevBuild !== null) {
                $prevBuild->injectRepositories($this->builds, $this->counters, $this->versions);
                $prevBuild->setOptionsHash(OrderVersions::newPath($hashFile, $hash));
                $prevBuild->setBuildSource(BuildSource::DOWNLOAD);
                $prevBuild->enqueue();
            } else {
                return null;
            }
        }
        $fileName = $dir . '/GUI-Generic.ino.bin';
        $fileNameOut = basename($fileName);
        if (!file_exists($fileName)) {
            return null;
        }
        $cmd = '';
        $script = $this->orderVersions()->buildData($current, BuildDataReader::BUILD_SCRIPT);
        if ($script !== null) {
            $cmd = nl2br($script);
            if (preg_match('/eesz=([^\s]+)/', $cmd, $m)) {
                $flashSize = '.m' . $m[1];
            } else {
                $flashSize = '';
            }
            if (preg_match('/\/gv([^\/]+)/', $cmd, $m)) {
                $version = '.v' . $m[1];
            } else {
                $version = '';
            }
            // Tryb w nazwie pliku (.test, .fork, .fork-test) — tryb główny bez oznaczenia
            $test = preg_match('#/(fork-test|fork|test)/bv#', $cmd, $m) ? '.' . $m[1] : '';
            $board = '';
            if (preg_match('/BOARD_NAME\s*([^<]+)</', $cmd, $m) && !empty(trim($m[1]))) {
                // Nazwa ze znakami specjalnymi powłoki jest w skrypcie w cudzysłowie (ShellWord); ukośnik z nazwy
                // płytki tworzyłby w nazwie pliku katalog
                $board .= '.' . str_replace([' ', '/', '\\'], '_', str_replace("'\\''", "'", trim(trim($m[1]), "'")));
            }
            if (preg_match('/JSON_DEFINITION\s*([^<]*?)</', $cmd, $m) && !empty(trim($m[1]))) {
                $board .= '.json';
            }
            if (preg_match('/TEMPLATE_JSON\s*([^<]*?)</', $cmd, $m) && !empty(trim($m[1]))) {
                $board .= '.tmpl';
            }
            $language = preg_match("/DUI_LANGUAGE=\"([^\"]+)\"/", $cmd, $m) ? '.' . $m[1] : '';
            $mode = self::esp32FileTag($cmd);
            $fileNameOut = str_replace('.ino.', "{$mode}{$version}{$test}{$board}{$flashSize}{$language}.", $fileNameOut);
            $fileNameOut = str_replace(',xtal=160', '.fCPU160', $fileNameOut);
            $fileNameOut = str_replace(',BoardModel=', '.bm', $fileNameOut);
        }
        $contentType = 'application/octet-stream';
        if ($type === 'gz') {
            $contentType = 'application/x-gzip';
            $filenameBin = $fileName;
            $fileNameOut .= '.gz';
            $fileName = $dir . '/' . $fileNameOut;
            if (!file_exists($fileName)) {
                $fp = gzopen($fileName, 'w9');
                if ($fp !== false) {
                    gzwrite($fp, (string) file_get_contents($filenameBin));
                    gzclose($fp);
                }
            }
        } elseif ($type === 'bin') {
            // typ 'bin' — zwykły plik binarny bez dodatkowego przetwarzania
        } elseif (self::esp32Fqbn($cmd) !== null && file_exists($dir . '/partitions.bin')) {
            $contentType = 'application/zip';
            $filenameBin = $fileNameOut;
            $fileNameOut .= '.zip';
            $fileName = $dir . '/' . $fileNameOut;
            $this->makeEsp32Zip($dir, $fileName, $filenameBin, $cmd);
        }
        if (!file_exists($fileName)) {
            return null;
        }
        return ['path' => $fileName, 'filename' => $fileNameOut, 'content_type' => $contentType];
    }
}
