<?php

namespace arduino_cli;

use App\Firmware\ArduinoBuildScript;
use App\Firmware\FirmwareDelivery;
use App\Firmware\JsonBoard;
use App\Firmware\OrderGuid;
use App\Firmware\OrderStore;
use App\Firmware\OrderValidation;
use App\Firmware\OrderVersions;
use App\Firmware\Options;
use App\Firmware\CPU;
use App\Firmware\Guid;
use App\Firmware\Hash;
use App\Firmware\PartitionTable;
use App\Firmware\Soc;

use App\Monitoring\BuildSource;
use App\Platformio\PioBuildScript;
use App\Platformio\PioEnvironments;
use App\Repository\CounterRepository;
use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Security\FirmwareRequest;
use App\Service\BuildDataReader;
use App\Scheduler\CompileLimit;
use App\Settings\Settings;
use App\Sources\SourceCommit;
use App\Sources\SourceMode;
use App\View\Fragments;
use Config\Languages;
use ZipArchive;

use function array_merge;
use function basename;
use function count;
use function dirname;
use function explode;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function in_array;
use function is_file;
use function is_string;
use function json_decode;
use function json_encode;
use function nl2br;
use function preg_match;
use function sprintf;
use function str_replace;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strtolower;
use function strtoupper;
use function substr;
use function trim;
use function unserialize;
use function usleep;

use const CODE_DIR;
use const DATA_DIR;
use const GUI_GENERIC;

/**
 * @author Goral64
 */
class Build
{
    private array $options = [];
    private string $optionsHash = '';
    private string $flags = '';
    private string $board = BOARD;
    private string $boardModel = '';
    private string $boardName = '';
    private string $templateBoard = '';
    private string $jsonBoard = '';
    private string $jsonDefinition = '""';
    private string $flash_size = BOARD_FLASH_SIZE;
    private string $fCPU = '';
    private bool $testMode = TEST;
    private string $hashUrl;
    /** Zamówienie nie do skompilowania (np. rozmiar pamięci z innego układu) */
    public const STATUS_INVALID = 'invalid';

    /** Znacznik w opcjach zamówienia kompilowanego przez PlatformIO (wybór w formularzu) — daje zamówieniu własny hash */
    public const PLATFORMIO_OPTION = 'GGB_PLATFORMIO';

    private string $mode = CPU::ESP8266;
    private string $configOption = '';
    private string $boardVersion = '';

    // Źródło bieżącego zlecenia (formularz / aktualizacja z urządzenia / pobranie) — celowo poza __sleep():
    // dotyczy zlecenia, nie zamówienia; po unserialize() wraca do wartości domyślnej
    private string $buildSource = BuildSource::FORM;

    // Repozytoria są null gdy obiekt pochodzi z unserialize() — patrz __wakeup()
    private ?FirmwareBuildRepository $firmwareBuildRepository = null;
    private ?FirmwareBuildVersionRepository $versionRepository = null;
    private ?CounterRepository $counterRepository = null;

    public function __construct(
        ?FirmwareBuildRepository $firmwareBuildRepository = null,
        ?FirmwareBuildVersionRepository $versionRepository = null,
        ?CounterRepository $counterRepository = null,
    ) {
        $this->firmwareBuildRepository = $firmwareBuildRepository;
        $this->versionRepository = $versionRepository;
        $this->counterRepository = $counterRepository;
        // Prefiks trybu (test/, fork/, fork-test/) — część ścieżki i GUID zamówienia; tryb główny bez prefiksu
        $prefix = SourceMode::current()->orderPrefix();
        $this->hashUrl = $prefix === '' ? '' : $prefix . '/';
        if ($firmwareBuildRepository !== null) {
            Hash::setRepository($firmwareBuildRepository);
        }
    }

    /**
     * Wyklucza repozytoria Doctrine z serializacji — zawierają obiekty których nie można serializować.
     * @return string[]
     */
    public function __sleep(): array
    {
        return [
            'options', 'optionsHash', 'flags', 'board', 'boardModel', 'boardName',
            'templateBoard', 'jsonBoard', 'jsonDefinition', 'flash_size', 'fCPU',
            'testMode', 'hashUrl', 'mode', 'configOption', 'boardVersion',
        ];
    }

    public function __wakeup(): void
    {
        // Po deserializacji (unserialize) repozytoria nie są dostępne
        $this->firmwareBuildRepository = null;
        $this->versionRepository = null;
        $this->counterRepository = null;
    }

    /**
     * Wstrzykuje repozytoria po deserializacji — wymagane przed wywołaniem buildBin().
     */
    public function setBuildSource(string $buildSource): void
    {
        $this->buildSource = $buildSource;
    }

    /**
     * Repozytoria dla obiektu odtworzonego z unserialize() (automatyczna rekompilacja nowej wersji GUI).
     * Wszystkie trzy są wymagane jawnie — bez repozytorium wersji zapis zamówienia pomijał wpis wersji,
     * przez co rekompilacja nie miała statusu, logów ani powiadomień o błędzie.
     */
    public function injectRepositories(
        ?FirmwareBuildRepository $firmwareBuildRepository,
        ?CounterRepository $counterRepository,
        ?FirmwareBuildVersionRepository $versionRepository,
    ): void {
        $this->firmwareBuildRepository = $firmwareBuildRepository;
        $this->versionRepository = $versionRepository;
        $this->counterRepository = $counterRepository;
    }

    public function getOptions(): array
    {
        return $this->options;
    }

    public function getBoard(): string
    {
        return $this->board;
    }

    public function getBoardModel(): string
    {
        return $this->boardModel;
    }

    public function getBoardName(): string
    {
        return $this->boardName;
    }

    public function getJsonBoard(): string
    {
        return $this->jsonBoard;
    }

    public function getJsonDefinition(): string
    {
        return $this->jsonDefinition;
    }

    public function getFlashSize(): string
    {
        return $this->flash_size;
    }

    public function getFCPU(): string
    {
        return $this->fCPU;
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function getBoardVersion(): string
    {
        return $this->boardVersion;
    }

    public function getOptionsHash(): string
    {
        return $this->optionsHash;
    }

    public function getFlags(): string
    {
        return $this->flags;
    }

    public function getConfigOption(): string
    {
        return $this->configOption;
    }

    public function isTestMode(): bool
    {
        return $this->testMode;
    }

    /** Prefiks trybu w ścieżce i GUID zamówienia (test/, fork/, fork-test/; tryb główny — pusty) */
    public function getModePrefix(): string
    {
        return $this->hashUrl;
    }

    /**
     * Zamówienie nie do skompilowania (rozmiar pamięci z innego układu, brak tabeli partycji…).
     */
    public function isInvalid(): bool
    {
        return $this->validation()->isInvalid();
    }

    private function validation(): OrderValidation
    {
        return new OrderValidation($this);
    }

    /**
     * Zleca kompilację zamówienia odtworzonego z zapisu (rekompilacja na bieżącą wersję firmware).
     */
    public function enqueue(): bool
    {
        return $this->buildBin();
    }

    public function getError(string $hash = ''): string
    {
        return $this->delivery()->error($hash);
    }

    public function getUpdate(string $hash = '', string $ver = ''): string
    {
        return $this->delivery()->update($hash, $ver);
    }

    public function getManifest(string $hash = ''): ?string
    {
        return $this->delivery()->manifest($hash);
    }

    public function getBinariesFilePath(string $hash): ?string
    {
        return $this->delivery()->binariesFilePath($hash);
    }

    /**
     * @return array{path: string, filename: string, content_type: string}|null
     */
    public function prepareFirmwareDownload(string $hash, string $type = ''): ?array
    {
        return $this->delivery()->prepareDownload($hash, $type);
    }

    /**
     * Wydawanie firmware — z repozytoriami, które zamówienie ma w tej chwili.
     */
    private function delivery(): FirmwareDelivery
    {
        return new FirmwareDelivery($this->firmwareBuildRepository, $this->versionRepository, $this->counterRepository);
    }

    /**
     * Wersje zamówienia — z repozytorium, które zamówienie ma w tej chwili.
     */
    private function versions(): OrderVersions
    {
        return new OrderVersions($this->versionRepository);
    }

    /**
     * Zapis zamówienia i liczniki — z repozytoriami, które zamówienie ma w tej chwili (po odtworzeniu z zapisu
     * dostaje je przez injectRepositories()).
     */
    private function store(): OrderStore
    {
        return new OrderStore($this->firmwareBuildRepository, $this->versionRepository, $this->counterRepository);
    }

    public function usesPlatformio(): bool
    {
        return in_array(self::PLATFORMIO_OPTION, $this->options, true);
    }

    /**
     * Zamówienie przez PlatformIO, którego tryb nie udostępnia już PlatformIO (wyłączone ustawienie, brak
     * platformio.ini albo środowiska układu) — nie kompiluje się po cichu przez arduino-cli.
     */
    public function platformioUnavailable(): bool
    {
        return $this->usesPlatformio() && $this->platformioEnvironment() === null;
    }

    /**
     * Środowisko platformio.ini dla zamówienia przez PlatformIO; null — zamówienie arduino-cli albo PlatformIO
     * niedostępne w trybie zamówienia.
     */
    private function platformioEnvironment(): ?string
    {
        if(!$this->usesPlatformio()) {
            return null;
        }
        $mode = SourceMode::fromOrderPath($this->optionsHash);
        $platformioIni = $mode->sourceDir(DATA_DIR) . '/platformio.ini';
        if(!Settings::getBool(PioEnvironments::settingKey($mode)) || !is_file($platformioIni)) {
            return null;
        }

        return PioEnvironments::forSoc(BoardCatalog::current()->soc($this->board), (string) file_get_contents($platformioIni));
    }

    public function build(): void
    {
        // Ponowienie przez GUID tylko w trybie zamówienia (formularz przenosi na właściwą stronę; tu na wypadek
        // ominięcia formularza) — GUID zawiera tryb, więc w innym trybie powstałoby inne zamówienie
        $stored = OrderGuid::stored();
        if($stored !== null && SourceMode::fromOrderPath($stored->optionsHash) !== SourceMode::current()) {
            echo json_encode([
                'error' => F('build.wrong_mode', ['mode' => SourceMode::fromOrderPath($stored->optionsHash)->urlPrefix() . '/']),
                'details' => '',
            ]);

            return;
        }
        $this->prepareBuild();
        // Opcje niedostępne na wybranym układzie (pole „soc” w builder.json) — formularz je blokuje, ale da się go ominąć
        $unsupported = $this->validation()->unsupportedOptions();
        if($unsupported !== []) {
            echo json_encode([
                'error' => F('build.options_soc', [
                    'chip' => Soc::label(BoardCatalog::current()->soc($this->board)),
                    'options' => implode(', ', $unsupported),
                ]),
                'details' => '',
            ]);

            return;
        }
        if($this->platformioUnavailable()) {
            echo json_encode([
                'error' => F('build.platformio_unavailable'),
                'details' => '',
            ]);

            return;
        }
        if($this->validation()->otaUnavailable()) {
            echo json_encode([
                'error' => F('build.no_ota_partition', ['option' => PartitionTable::OTA_OPTION]),
                'details' => '',
            ]);

            return;
        }
        if(($blocked = $this->validation()->partitionBlockedOptions()) !== []) {
            echo json_encode([
                'error' => F('build.options_flash', ['options' => implode(', ', $blocked)]),
                'details' => '',
            ]);

            return;
        }
        $this->makeBin();
    }

    protected function prepareOptions(): void
    {
        // ESP8266/ESP8285 zawsze 160 MHz — formularz nie pokazuje już wyboru;
        // prepareBuild() dokleja taktowanie tylko dla ESP8266. Rekompilacje zapisanych zamówień tu nie trafiają,
        // więc zamówienia 80 MHz zostają 80 MHz.
        $this->fCPU = ',xtal=160';
        if(!empty($_POST['checkbox'])) {
            // FCPU160 z dawnego formularza albo szablonu — już nie opcja
            if(($key = array_search('FCPU160', $_POST['checkbox'])) !== false) {
                unset($_POST['checkbox'][$key]);
            }
            $this->options = $_POST['checkbox'];
            sort($this->options);
        }
        $this->options = array_merge(GUI_DEF_FLAGS, $this->options);
        // Kompilator z formularza (pole widoczne, gdy tryb udostępnia PlatformIO); domyślnie arduino-cli
        if(($_POST['compiler'] ?? '') === 'platformio') {
            $this->options[] = self::PLATFORMIO_OPTION;
        }
        foreach($this->options as $option) {
            if(str_starts_with($option, 'SUPLA_DIRECT_LINKS')) {
                $this->options = array_diff($this->options, ['BEARSSL_SSL_BASIC']);
                sort($this->options);
                break;
            }
        }
    }

    protected function prepareBuild(): void
    {
        $this->testMode = TEST;
        $this->flags = $this->testMode ? ' -DBUILDER_TEST' : '';
        $this->prepareOptions();

        $this->board = !empty($_POST['board'])
            ? $_POST['board'] == 'GUID_DEFINED'
                ? $_POST['board_guid']
                : $_POST['board']
            : BOARD;
        $jsonDefinitionInput = is_string($_POST['json_definition'] ?? null) ? $_POST['json_definition'] : '';
        // Ponowienie przez GUID: szablon płytki i definicję JSON bierze się z zapisanego zamówienia — formularz ich
        // nie niesie (dostarcza tylko opcje, pamięć i taktowanie), a bez nich powstawało inne firmware
        $stored = OrderGuid::stored();
        if($stored !== null) {
            // Ponowienie przez GUID kompiluje tym samym kompilatorem co zamówienie
            $this->options = array_values(array_diff($this->options, [self::PLATFORMIO_OPTION]));
            if($stored->usesPlatformio()) {
                $this->options[] = self::PLATFORMIO_OPTION;
            }
            if($stored->jsonBoard !== '') {
                $this->board = $stored->jsonBoard;
            }
            elseif(!in_array($stored->jsonDefinition, ['', '""'], true)) {
                $this->board = 'JSON_DEFINED';
                $jsonDefinitionInput = $stored->jsonDefinition;
            }
        }
        if(!(new Board())->validBoard($this->board)) {
            if((new JsonBoard())->validBoard($this->board)) {
                $this->jsonBoard = $this->board;
                $this->jsonDefinition = JsonBoardDefines::$DEFINES[$this->board];
                $jsonDefinition = json_decode($this->jsonDefinition);
                $jsonDefinition = JsonBoard::translateFromOld2New($jsonDefinition);
                $this->boardName = $jsonDefinition->NAME;
                $this->flags .= " '-DTEMPLATE_JSON=\\\"" . str_replace('"', '\\\\\"', $this->jsonDefinition) . "\\\"'";
                $this->board = (new JsonBoard())->getBoardForBuild($this->board);
                $this->options[] = 'TEMPLATE_BOARD_JSON';
            }
            else {
                if($this->board == 'JSON_DEFINED') {
                    $this->jsonDefinition = $jsonDefinitionInput;
                    $jsonDefinition = json_decode($this->jsonDefinition);
                    $jsonDefinition = JsonBoard::translateFromOld2New($jsonDefinition);
                    $this->boardName = $jsonDefinition->NAME;
                    $this->flags .= " '-DTEMPLATE_JSON=\\\"" . str_replace(
                            '"',
                            '\\\\\"',
                            json_encode($jsonDefinition)
                        ) . "\\\"'";
                    $cpu = (new JsonBoard())->getCpuByDefinition($jsonDefinition);
                    $this->board = (new JsonBoard())->translateBoard($cpu);
                    $this->options[] = 'TEMPLATE_BOARD_JSON';
                }
            }
        }
        $this->boardModel = !empty($_POST['board-model']) ? $_POST['board-model'] : '';
        $this->flash_size = !empty($_POST['flash-size']) ? $_POST['flash-size'] : BOARD_FLASH_SIZE;
        $this->board .= ':' . $this->flash_size;
        [$this->mode] = explode(':', $this->board);
        $this->mode = strtoupper($this->mode);
        if($this->mode == CPU::ESP8266) {
            $this->boardVersion = BOARD_VERSION;
            $this->board .= $this->fCPU;
        }
        else {
            $this->boardVersion = BOARD32_VERSION;
            // Pole FCPU160 formularz dla ESP32 tylko ukrywa (zostaje zaznaczone) — taktowanie dotyczy wyłącznie ESP8266
            $this->fCPU = '';
        }
        $this->optionsHash = $this->hashUrl . 'bv' . BUILDER_PATH_VERSION . '/gv' . GUI_VERSION . '/' . Languages::firmwareLanguage() . '/' . md5(
                implode(
                    ':',
                    $this->options
                ) . ":$this->board:$this->jsonBoard:$this->jsonDefinition:" . Languages::firmwareLanguage() . ($this->hashUrl ? ':' . $this->hashUrl : '')
            );
        if($stored !== null) {
            $this->optionsHash = OrderGuid::keptPath($stored, $this) ?? $this->optionsHash;
        }
        // Flaga zawsze — SuplaDeviceGUI bez flagi jest po angielsku (GUI-Generic było po polsku)
        $this->flags .= " '-DUI_LANGUAGE=\"" . Languages::firmwareLanguage() . "\"'";
        $this->flags .= (empty($this->options) ? '' : ' -D' . implode(' -D', $this->options));
    }

    /**
     * Zapisane zamówienie (do rekompilacji na nowej wersji GUI): baza, a zapasowo dawny plik metas/.
     */
    private function storedBuild(string $hash): ?Build
    {
        return Hash::getFromMetaFile($hash)?->build;
    }

    public function getBinaries($hash = ''): void
    {
        $fileName = DATA_DIR . '/symlinks/' . $hash;
        if(empty($hash) || !file_exists($fileName)) {
            echo '';
            return;
        }
        $contentType = 'application/octet-stream';
        header('Content-Type: ' . $contentType);
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($fileName));
        readfile($fileName);
        if(str_contains($fileName, '/GUI-Generic')) {
            $this->store()->incrementCounter('downloaded');
            $this->store()->incrementCounter('installed');
            // Per-hash i per-version — instalacja OTA inkrementuje downloads i installs
            if ($this->firmwareBuildRepository !== null) {
                $this->firmwareBuildRepository->incrementDownloads($hash);
                $this->firmwareBuildRepository->incrementInstalls($hash);
            }
            if ($this->versionRepository !== null) {
                $entity = $this->firmwareBuildRepository?->findByHash($hash);
                if ($entity !== null && $entity->getHashUrl() !== '') {
                    $this->versionRepository->incrementDownloads($entity->getHashUrl());
                    $this->versionRepository->incrementInstalls($entity->getHashUrl());
                }
            }
        }
        exit();
    }

    public function getBin($hash = '', $type = ''): void
    {
        if(empty($hash)) {
            $fileName = DATA_DIR . '/' . $this->optionsHash . '/GUI-Generic.ino.bin';
            if(file_exists($fileName)) {
                //$link = F("Jeśli okienko pobierania nie pojawiło się automatycznie kliknij ") . " <a href='" . BASEURL . "?firmware={$this->optionsHash}'>" . F("link") . "</a>\n\n";
                $detail = $this->versions()->buildData($this->optionsHash, BuildDataReader::STATUS_LOG);
                $hashFile = Hash::getFromFilePatch($this->optionsHash);
                echo json_encode(['firmware' => $hashFile->symlink, // @formatter:off
                                    'status' => Fragments::message(Fragments::OK, T('build.done')),
                                    'details' => Fragments::text($detail ?? ''),
                                    'host' => $_SERVER['HTTP_HOST'], 'otaext' => str_starts_with($this->mode, 'ESP32') ? 'gz' : 'bin',
                                    'esp32' =>  str_starts_with($this->mode, 'ESP32'),
                                  ]);// @formatter:on
            }
        }
        else {
            $hash = str_replace('..', '', $hash);
            if(file_exists(DATA_DIR . '/symlinks/' . $hash)) {
                if($hashFile = Hash::getFromSymlink(DATA_DIR . '/symlinks/' . $hash)) {
                    if(substr($hashFile->bv, 2) !== BUILDER_PATH_VERSION || substr($hashFile->gv, 2) !== GUI_VERSION) {
                        $prevBuild = $this->storedBuild($hash);
                        if($prevBuild !== null) {
                            $prevBuild->injectRepositories($this->firmwareBuildRepository, $this->counterRepository, $this->versionRepository);
                            $prevBuild->setOptionsHash(
                                ($hashFile->test ? $hashFile->test . '/' : '') . implode(
                                    '/',
                                    ['bv' . BUILDER_PATH_VERSION, 'gv' . GUI_VERSION, $hashFile->lang, $hashFile->symlink]
                                )
                            );
                            $prevBuild->setBuildSource(BuildSource::DOWNLOAD);
                            $prevBuild->buildBin();
                        }
                        else {
                            return;
                        }
                    }
                }
                else {
                    return;
                }
            }
            else {
                return;
            }
            $fileName = DATA_DIR . '/symlinks/' . $hash . '/GUI-Generic.ino.bin';
            $fileNameOut = basename($fileName);
            if(file_exists($fileName)) {
                $cmd = '';
                $script = $this->versions()->buildData($this->versions()->linkedPath($hash), BuildDataReader::BUILD_SCRIPT);
                if($script !== null) {
                    $flashSize = '';
                    $version = '';
                    $test = '';
                    $board = '';
                    $mode = '';
                    $m = [];
                    $cmd = nl2br($script);
                    if(preg_match('/eesz=([^\s]+)/', $cmd, $m)) {
                        $flashSize = '.m' . $m[1];
                    }
                    if(preg_match('/\/gv([^\/]+)/', $cmd, $m)) {
                        $version = '.v' . $m[1];
                    }
                    if(preg_match('#/(fork-test|fork|test)/bv#', $cmd, $m)) {
                        $test = '.' . $m[1];
                    }
                    if(preg_match('/BOARD_NAME\s*([^<]+)</', $cmd, $m)) {
                        if(!empty(trim($m[1]))) {
                            $board .= '.' . str_replace(' ', '_', $m[1]);
                        }
                    }
                    if(preg_match('/JSON_DEFINITION\s*([^<]*?)</', $cmd, $m)) {
                        if(!empty(trim($m[1]))) {
                            $board .= '.json';
                        }
                    }
                    if(preg_match('/TEMPLATE_JSON\s*([^<]*?)</', $cmd, $m)) {
                        if(!empty(trim($m[1]))) {
                            $board .= '.tmpl';
                        }
                    }
                    if(preg_match("/DUI_LANGUAGE=\"([^\"]+)\"/", $cmd, $m)) {
                        $language = '.' . $m[1];
                    }
                    else {
                        $language = '';
                    }
                    $mode = FirmwareDelivery::esp32FileTag($cmd);
                    $fileNameOut = str_replace(
                        '.ino.',
                        "{$mode}{$version}{$test}{$board}{$flashSize}{$language}.",
                        $fileNameOut
                    );
                    $fileNameOut = str_replace(',xtal=160', '.fCPU160', $fileNameOut);
                    $fileNameOut = str_replace(',BoardModel=', '.bm', $fileNameOut);
                }
                $contentType = 'application/octet-stream';
                if($type == 'gz') {
                    $contentType = 'application/x-gzip';
                    $filenameBin = $fileName;
                    $fileNameOut .= '.gz';
                    $fileName = DATA_DIR . '/symlinks/' . $hash . '/' . $fileNameOut;
                    if(!file_exists($fileName)) {
                        $fp = gzopen($fileName, 'w9');
                        gzwrite($fp, file_get_contents($filenameBin));
                        gzclose($fp);
                    }
                }
                // @noinspection PhpStatementHasEmptyBodyInspection
                elseif($type == 'bin') {
                    // typ 'bin' — zwykły plik binarny bez dodatkowego przetwarzania
                }
                elseif(FirmwareDelivery::esp32Fqbn($cmd) !== null) {
                    if(file_exists(DATA_DIR . '/symlinks/' . $hash . '/partitions.bin')) {
                        $contentType = 'application/zip';
                        $filenameBin = $fileNameOut;
                        $fileNameOut .= '.zip';
                        $fileName = DATA_DIR . '/symlinks/' . $hash . '/' . $fileNameOut;
                        $this->delivery()->makeEsp32Zip(DATA_DIR . '/symlinks/' . $hash, $fileName, $filenameBin, $cmd);
                        if($type == 'gz') {
                            $contentType = 'application/x-gzip';
                            $filenameBin = $fileNameOut;
                            $fileNameOut .= '.gz';
                            $fileName = DATA_DIR . '/symlinks/' . $hash . '/' . $fileNameOut;
                            if(!file_exists($fileName)) {
                                $fp = gzopen($fileName, 'w9');
                                gzwrite($fp, file_get_contents($filenameBin));
                                gzclose($fp);
                            }
                        }
                    }
                }
                header('Content-Description: File Transfer');
                header('Content-Type: ' . $contentType);
                header('Content-Disposition: attachment; filename="' . $fileNameOut . '"');
                header('Expires: 0');
                header('Cache-Control: must-revalidate');
                header('Pragma: public');
                header('Content-Length: ' . filesize($fileName));
                readfile($fileName);
                $this->store()->incrementCounter('downloaded');
                // Per-hash i per-version — pobieranie ręczne inkrementuje tylko downloads
                if ($this->firmwareBuildRepository !== null) {
                    $this->firmwareBuildRepository->incrementDownloads($hash);
                }
                if ($this->versionRepository !== null) {
                    $entity = $this->firmwareBuildRepository?->findByHash($hash);
                    if ($entity !== null && $entity->getHashUrl() !== '') {
                        $this->versionRepository->incrementDownloads($entity->getHashUrl());
                    }
                }
                exit();
            }
        }
    }

    protected function makeBin(): void
    {
        $timeout = TIMEOUT + ($this->mode == CPU::ESP8266 ? 0 : Settings::getInt('compile.timeout_esp32_extra'));
        set_time_limit($timeout + 60);
        $startTime = time();
        if($this->testMode) {
            if(file_exists(DATA_DIR . '/' . $this->optionsHash . '/GUI-Generic.ino.bin')) {
                unlink(DATA_DIR . '/' . $this->optionsHash . '/GUI-Generic.ino.bin');
            }
            if(file_exists(DATA_DIR . '/' . $this->optionsHash . '/partitions.bin')) {
                unlink(DATA_DIR . '/' . $this->optionsHash . '/partitions.bin');
            }
            if(file_exists(DATA_DIR . '/' . $this->optionsHash . '/bootloader.bin')) {
                unlink(DATA_DIR . '/' . $this->optionsHash . '/bootloader.bin');
            }
            if(file_exists(DATA_DIR . '/' . $this->optionsHash . '/boot_app0.bin')) {
                unlink(DATA_DIR . '/' . $this->optionsHash . '/boot_app0.bin');
            }
            if(file_exists(DATA_DIR . '/' . $this->optionsHash . '/error.log')) {
                unlink(DATA_DIR . '/' . $this->optionsHash . '/error.log');
            }
            if(file_exists(DATA_DIR . '/' . $this->optionsHash . '/status.log')) {
                unlink(DATA_DIR . '/' . $this->optionsHash . '/status.log');
            }
            if(file_exists(DATA_DIR . '/' . $this->optionsHash . '/cmd.sh')) {
                unlink(DATA_DIR . '/' . $this->optionsHash . '/cmd.sh');
            }
        }
        if(file_exists(DATA_DIR . '/' . str_replace('/', '_', $this->optionsHash) . '.sh')
            || file_exists(DATA_DIR . '/' . str_replace('/', '_', $this->optionsHash) . '.sh.run')
            || ($this->testMode == false && file_exists(DATA_DIR . '/' . $this->optionsHash))) {
            // Czekaj aż zakończy się budowanie binarki (plik .bin, error.log albo wynik w bazie) lub timeout.
            // Wynik w bazie: app:build:set-status zapisuje dane kompilacji i usuwa ich pliki z katalogu wersji.
            while(!file_exists(DATA_DIR . '/' . $this->optionsHash . '/GUI-Generic.ino.bin')
                && !$this->versions()->hasBuildError($this->optionsHash)
                && $startTime > time() - $timeout) {
                usleep(250000);
            }
            if(file_exists(DATA_DIR . '/' . $this->optionsHash . '/GUI-Generic.ino.bin')) {
                sleep(5);
                $this->getBin();
            }
            elseif($this->versions()->hasBuildError($this->optionsHash)) {
                // coś poszło nie tak :(
                $error = $this->versions()->buildData($this->optionsHash, BuildDataReader::ERROR_LOG) ?? '';
                // Dziennik zawiera dane z zamówienia (definicję płytki) — wyświetlany jako tekst, nie HTML
                $details = Fragments::details([['type' => 'log', 'log' => $error]]);
                $tooLarge = PartitionTable::imageTooLarge($error);
                if($tooLarge !== null) {
                    $details = Fragments::text(T('build.image_too_large', $tooLarge));
                }
                elseif(str_contains($error, 'will not fit in region')) {
                    $details = Fragments::text(T('build.too_big'));
                }
                echo json_encode([
                    'error' => Fragments::message(Fragments::ERROR, T('build.error')),
                    'details' => $details,
                ]);
            }
            else {
                if(file_exists(DATA_DIR . '/' . str_replace('/', '_', $this->optionsHash) . '.sh')) {
                    $details = T('build.queued');
                    echo json_encode([
                        'error' => Fragments::message(Fragments::ERROR, T('build.server_busy')),
                        'details' => Fragments::text($details),
                    ]);
                }
                elseif(file_exists(DATA_DIR . '/' . str_replace('/', '_', $this->optionsHash) . '.sh.run')) {
                    $details = T('build.in_progress');
                    echo json_encode([
                        'error' => Fragments::message(Fragments::ERROR, T('build.server_overloaded')),
                        'details' => Fragments::text($details),
                    ]);
                }
                else {
                    $details = T('build.timeout', ['seconds' => $timeout]);
                    echo json_encode([
                        'error' => Fragments::message(Fragments::ERROR, T('build.error')),
                        'details' => Fragments::text($details),
                    ]);
                }
            }
        }
        elseif(!$this->buildBin()) {
            echo json_encode([
                'error' => Fragments::message(Fragments::ERROR, T('build.server_busy')),
                'details' => Fragments::text(T('build.sources_updating')),
            ]);
        }
        else {
            $this->makeBin();
        }
    }

    /**
     * Zapisuje zadanie kompilacji do kolejki. false — źródła trybu nie są jeszcze w wersji zamówienia (trwa albo nie
     * udała się ich aktualizacja), zadanie nie powstało; true — w pozostałych przypadkach, także gdy nie było czego
     * kolejkować.
     */
    protected function buildBin(): bool
    {
        // Host buildera, z którego firmware pobiera aktualizacje (SDG: OTA_BUILDER_HOST, protokół dobiera firmware);
        // puste ustawienie — adres wpisany w firmware. Wartość sprawdzona wzorcem ustawienia (bez znaków powłoki)
        $builderHost = Settings::get('compile.builder_host');
        $hashFile = Hash::getFromFilePatch($this->optionsHash);
        $test = $hashFile->test ?? '';
        $symlink = $hashFile->symlink ?? '';
        // Zamówienie z rozmiarem pamięci z innego układu zawsze kończy się błędem kompilacji —
        // nie ma po co go kolejkować; w bazie dostaje status „invalid” (dotyczy zamówień sprzed walidacji)
        if($this->isInvalid()) {
            $this->store()->markInvalid($symlink);
            return true;
        }
        // To samo zadanie już czeka albo trwa (pobranie firmware lub zapytanie urządzenia w trakcie kompilacji) —
        // ponowny zapis skryptu uruchomiłby drugą kompilację tego samego szkicu, a jej --clean czyści katalog
        // pierwszej i obie kończą się błędem „opening dependency file … No such file or directory”
        $queued = DATA_DIR . '/' . str_replace('/', '_', $this->optionsHash) . '.sh';
        if(file_exists($queued) || file_exists($queued . '.run')) {
            return true;
        }
        // Tryb zamówienia bez źródeł (ustawienia usunięte albo repozytorium jeszcze niesklonowane) — nie ma z czego
        // budować; dotyczy też pobierania i zapytań urządzeń, które zlecałyby rekompilację
        if(!SourceMode::fromOrderPath($this->optionsHash)->isReady(DATA_DIR)) {
            return true;
        }
        // Zamówienie przez PlatformIO w trybie, który go już nie udostępnia — nie kompiluje się przez arduino-cli
        if($this->platformioUnavailable()) {
            return true;
        }
        // Źródła i biblioteki z repozytorium trybu zamówienia (/, /test, /fork, /fork-test) — także przy rekompilacji
        // starego zamówienia wywołanej z innego trybu (np. zapytanie urządzenia)
        $mode = SourceMode::fromOrderPath($this->optionsHash);
        $sourceDir = DATA_DIR . '/github/' . $mode->directory();
        // Commit źródeł z chwili zamówienia — kolejka rozpakowuje go do $snapshot przed kompilacją, więc aktualizacja
        // źródeł trybu w czasie oczekiwania nie podmienia kodu pod wersją zamówienia
        $commit = SourceCommit::forOrder($mode, DATA_DIR, OrderVersions::guiVersionOf($this->optionsHash));
        if($commit === null) {
            return false;
        }
        $hash = str_replace('/', '_', $this->optionsHash);
        $snapshot = CODE_DIR . "/zrodla_{$hash}";
        $libs = [];
        foreach(GUI_GENERIC_LIB as $ggLib) {
            $libs[] = "\${ZRODLA}/lib/$ggLib";
        }
        $ggLibs = join(',', $libs);
        $sh = DATA_DIR . "/{$hash}.sh";
        $output = DATA_DIR . '/' . $this->optionsHash;
        // Układ, adres bootloadera (merged.bin) i flaga układu z katalogu płytek — dawniej na sztywno dla 7 płytek
        $catalog = BoardCatalog::current();
        $mcu = $catalog->mcu($this->board);
        $offset = $catalog->bootloaderOffset($this->board);
        $soc = $catalog->soc($this->board);
        if(BoardCatalog::isRiscV($soc)) {
            $this->configOption = '-DCONFIG_IDF_TARGET_' . strtoupper($soc);
        }
        // Katalog esptool dla ESP32 zależy od wersji rdzenia (wybór w panelu) — nie może być wpisany na stałe
        $esptoolVersion = Board::esptoolVersion(implode(':', array_slice(explode(':', $this->board), 0, 3)));
        $esptoolDir = $esptoolVersion !== null ? ARDUINO_DATA_DIR . '/packages/esp32/tools/esptool_py/' . $esptoolVersion : '';
        $buildFlags = $this->validation()->buildFlags();
        $defines = "{$this->configOption} '-DBUILD_VERSION=\\\"" . GUI_VERSION . "\\\"' '-DOPTIONS_HASH=\\\"{$symlink}\\\"' '-DPSTR_ALIGN=1'" . ($builderHost !== '' ? " '-DOTA_BUILDER_HOST=\\\"{$builderHost}\\\"'" : '') . $buildFlags;
        $fqbn = $this->board;
        $flashSize = '4MB';
        $partitionsCopy = '';
        $partitionFile = null;
        $pioFqbn = null;
        if(str_starts_with($this->board, 'esp8266')) {
            $fqbn .= ',ssl=basic';
            $properties = " --build-property \"build.extra_flags=-D{$this->mode} {$defines}\"";
        }
        else {
            // build.extra_flags rdzenia ESP32 niesie -DESP32, CORE_DEBUG_LEVEL, flagi USB układu i tryb Zigbee —
            // nadpisanie gubiło je w każdej kompilacji; flagi buildera idą do compiler.{c,cpp,S}.extra_flags
            $properties = '';
            foreach(['c', 'cpp', 'S'] as $language) {
                $properties .= " --build-property \"compiler.{$language}.extra_flags={$defines}\"";
            }
            $table = $this->validation()->partitionTable();
            $partitionFile = PartitionDeclarations::fileFromFlashSize($this->board);
            if($partitionFile !== null) {
                // Tabela partycji firmware (sekcja PARTITIONS): partitions.csv w katalogu szkicu ma w rdzeniu
                // pierwszeństwo przed schematem płytki; limit firmware — największa partycja aplikacji tabeli
                $fqbn = BoardCatalog::baseFqbn($this->board);
                $partitionsCopy = "\ncp \${ZRODLA}/partitions/{$partitionFile}.csv " . GUI_GENERIC . "_{$hash}/partitions.csv";
                $properties .= ' --build-property upload.maximum_size=' . ($table->appSize ?? 0);
            }
            $withOption = static fn(string $fqbn, string $option): string => $fqbn . (substr_count($fqbn, ':') > 2 ? ',' : ':') . $option;
            // Zigbee (SuplaDeviceGUI wymaga koordynatora): tryb ZCZR z menu płytki — biblioteki stosu Zigbee
            // i -DZIGBEE_MODE_ZCZR
            if(in_array('SUPLA_ZIGBEE', $this->options, true) && $catalog->hasOption($this->board, 'ZigbeeMode', 'zczr')) {
                $fqbn = $withOption($fqbn, 'ZigbeeMode=zczr');
            }
            // Tabela większa niż domyślne 4 MB (np. 8 MB): rozmiar pamięci w nagłówku obrazu i merged.bin musi objąć
            // całą tabelę, inaczej bootloader odrzuca partycje poza zadeklarowaną pamięcią
            if($table !== null && $table->flashMb !== 4) {
                $flashSize = "{$table->flashMb}MB";
                if($catalog->hasOption($this->board, 'FlashSize', "{$table->flashMb}M")) {
                    $fqbn = $withOption($fqbn, "FlashSize={$table->flashMb}M");
                }
                else {
                    // Płytka bez menu FlashSize (d32 — stałe 4 MB w boards.txt): rozmiar przez właściwość budowania,
                    // a PlatformIO dostaje go jak z menu (ggb_env.py → board_build.flash_size)
                    $properties .= " --build-property build.flash_size={$flashSize}";
                    $pioFqbn = $withOption($fqbn, "FlashSize={$table->flashMb}M");
                }
            }
        }
        $cmd = (new ArduinoBuildScript(
            script: $sh,
            output: $output,
            hash: $hash,
            snapshot: $snapshot,
            sourceDir: $sourceDir,
            commit: $commit,
            testMode: $this->testMode,
            libraries: $ggLibs,
            partitionsCopy: $partitionsCopy,
            fqbn: $fqbn,
            properties: $properties,
            flags: $buildFlags,
            board: $this->board,
            boardName: $this->boardName,
            jsonBoard: $this->jsonBoard,
            jsonDefinition: $this->jsonDefinition,
            guid: Guid::format($symlink, true),
            esptoolDir: $esptoolDir,
            chip: $mcu,
            flashSize: $flashSize,
            bootloaderOffset: $offset,
            jobs: CompileLimit::jobsShell(Settings::getInt('compile.jobs'), DATA_DIR),
        ))->render();
        // Zamówienie przez PlatformIO (wybór w formularzu) — skrypt dla kontenera platformio zamiast arduino-cli
        $pioEnvironment = $this->platformioEnvironment();
        if($pioEnvironment !== null) {
            $esp32 = !str_starts_with($this->board, 'esp8266');
            $cmd = (new PioBuildScript(
                script: $sh,
                output: $output,
                project: CODE_DIR . "/pio_{$hash}",
                snapshot: $snapshot,
                sourceDir: $sourceDir,
                commit: $commit,
                testMode: $this->testMode,
                environment: $pioEnvironment,
                fqbn: $pioFqbn ?? $fqbn,
                partitions: $partitionFile !== null ? "partitions/{$partitionFile}.csv" : '',
                flags: $buildFlags,
                version: GUI_VERSION,
                optionsHash: $symlink,
                builderHost: $builderHost,
                board: $this->board,
                boardName: $this->boardName,
                jsonBoard: $this->jsonBoard,
                jsonDefinition: $this->jsonDefinition,
                guid: Guid::format($symlink, true),
                flashSize: $esp32 ? $flashSize : '',
                bootloaderOffset: $esp32 ? $offset : '',
                jobs: CompileLimit::jobsShell(Settings::getInt('compile.jobs'), DATA_DIR),
            ))->render();
        }
        // Skrypt nie tworzy symlinks/<hash> — bieżącą wersję zamówienia wskazuje baza (currentVersionPath())
        file_put_contents($sh, $cmd);
        chmod($sh, 0777);
        // Zamówienia ESP32 sprzed poprawki mają w zapisanym obiekcie taktowanie z ukrytego pola FCPU160 —
        // rekompilacja (nowa wersja GUI) przepisywałaby je z powrotem do zamówienia; dotyczy wyłącznie ESP8266
        if($this->mode !== CPU::ESP8266) {
            $this->fCPU = '';
        }
        $serialized = serialize($this);
        // Zamówienie w bazie (firmware_builds.serialized_build); plik metas/ tylko gdy bazy nie ma (obiekt bez repozytoriów)
        if(!$this->store()->hasDatabase()) {
            file_put_contents(DATA_DIR . "/metas/{$symlink}", $serialized);
        }
        $this->store()->save($this, $symlink, $serialized, $this->buildSource);
        $this->store()->incrementCounter('generated');
        $this->testMode = false;

        return true;
    }

    /**
     * GUID, jaki dostałoby zamówienie z podanymi danymi formularza — bez zapisu i kompilacji (app:build:check-guid).
     *
     * @param array<string, mixed> $post
     */
    public function previewGuid(array $post): string
    {
        $saved = $_POST;
        $_POST = $post;
        try {
            $this->prepareBuild();
        } finally {
            $_POST = $saved;
        }

        return basename($this->optionsHash);
    }

    /**
     * @param string $optionsHash
     */
    public function setOptionsHash($optionsHash): void
    {
        $this->optionsHash = $optionsHash;
    }
}
