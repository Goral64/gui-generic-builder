<?php

namespace arduino_cli;

use App\Firmware\JsonBoard;
use App\Firmware\Options;
use App\Firmware\CPU;
use App\Firmware\Guid;
use App\Firmware\Hash;
use App\Firmware\PartitionTable;
use App\Firmware\Soc;

use App\Entity\FirmwareBuild as FirmwareBuildEntity;
use App\Entity\FirmwareBuildVersion as FirmwareBuildVersionEntity;
use App\DataSync\VersionDirectory;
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
use App\Sources\OrderPath;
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
use function readlink;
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
     * Wszystkie trzy są wymagane jawnie — bez repozytorium wersji saveMetaToDb() pomijał wpis wersji,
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
        $stored = $this->storedForGuid();
        if($stored !== null && SourceMode::fromOrderPath($stored->optionsHash) !== SourceMode::current()) {
            echo json_encode([
                'error' => F('build.wrong_mode', ['mode' => SourceMode::fromOrderPath($stored->optionsHash)->urlPrefix() . '/']),
                'details' => '',
            ]);

            return;
        }
        $this->prepareBuild();
        // Opcje niedostępne na wybranym układzie (pole „soc” w builder.json) — formularz je blokuje, ale da się go ominąć
        $unsupported = $this->unsupportedOptions();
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
        if($this->otaUnavailable()) {
            echo json_encode([
                'error' => F('build.no_ota_partition', ['option' => PartitionTable::OTA_OPTION]),
                'details' => '',
            ]);

            return;
        }
        if(($blocked = $this->partitionBlockedOptions()) !== []) {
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
        $stored = $this->storedForGuid();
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
            $this->keepStoredGuid($stored);
        }
        // Flaga zawsze — SuplaDeviceGUI bez flagi jest po angielsku (GUI-Generic było po polsku)
        $this->flags .= " '-DUI_LANGUAGE=\"" . Languages::firmwareLanguage() . "\"'";
        $this->flags .= (empty($this->options) ? '' : ' -D' . implode(' -D', $this->options));
    }

    /**
     * Ścieżka wersji (względem DATA_DIR), na którą wskazuje symlink zamówienia — ostatnia zakończona kompilacja.
     * Tylko odczyt zapasowy (zamówienia bez wpisów wersji w bazie); skrypt kompilacji nie tworzy już symlinków.
     */
    private function linkedVersionPath(string $hash): string
    {
        $target = @readlink(DATA_DIR . '/symlinks/' . $hash);

        return $target === false ? '' : str_replace(DATA_DIR . '/', '', $target);
    }

    /**
     * Bieżąca wersja zamówienia — ta do pobrania: najnowsza „ready” w bazie z plikiem firmware na dysku,
     * a zapasowo cel symlinks/<hash>. Ścieżka względem DATA_DIR albo '' (nie ma czego pobrać).
     */
    private function currentVersionPath(string $hash): string
    {
        foreach($this->versionRepository?->findPathsForHash($hash) ?? [] as $row) {
            if($row['status'] === 'ready' && is_file(DATA_DIR . '/' . $row['path'] . '/GUI-Generic.ino.bin')) {
                return $row['path'];
            }
        }
        $linked = $this->linkedVersionPath($hash);

        return $linked !== '' && is_file(DATA_DIR . '/' . $linked . '/GUI-Generic.ino.bin') ? $linked : '';
    }

    /**
     * Ostatnia zakończona kompilacja zamówienia (gotowa albo z błędem) — do podglądu błędu. Zapasowo symlink.
     */
    private function finishedVersionPath(string $hash): string
    {
        foreach($this->versionRepository?->findPathsForHash($hash) ?? [] as $row) {
            if(in_array($row['status'], ['ready', 'error'], true)) {
                return $row['path'];
            }
        }

        return $this->linkedVersionPath($hash);
    }

    /**
     * Wersja GUI z ścieżki wersji ([test/]bv…/gv<wersja>/<język>/<hash>), '' gdy ścieżka pusta lub nieznana.
     */
    private static function guiVersionOf(string $versionPath): string
    {
        return $versionPath === '' ? '' : (VersionDirectory::fromPath($versionPath)->guiVer ?? '');
    }

    /**
     * Czy ścieżka wersji odpowiada bieżącym wersjom buildera z builder.json (bv) i firmware (gv) — inaczej
     * firmware trzeba skompilować od nowa.
     */
    private static function isCurrentVersionPath(string $versionPath): bool
    {
        $dir = $versionPath === '' ? null : VersionDirectory::fromPath($versionPath);

        return $dir !== null && $dir->builderVer === BUILDER_PATH_VERSION && $dir->guiVer === GUI_VERSION;
    }

    /**
     * Ścieżka nowej wersji zamówienia dla bieżącego GUI. Pusty język (dawne zamówienia bv…/gv…//<hash> z 2025 r.,
     * wszystkie polskie — bez flagi UI_LANGUAGE) zastępuje „pl”, zamiast przenosić „//” do kolejnych wersji.
     */
    private static function newVersionPath(Hash $hashFile, string $hash): string
    {
        return ($hashFile->test ? $hashFile->test . '/' : '') . implode(
            '/',
            ['bv' . BUILDER_PATH_VERSION, 'gv' . GUI_VERSION, $hashFile->lang !== '' ? $hashFile->lang : 'pl', $hash]
        );
    }

    /**
     * Status i dane kompilacji wersji z bazy (null: brak repozytorium albo wpisu).
     *
     * @return array{status: string, errorLog: ?string, statusLog: ?string, buildScript: ?string}|null
     */
    private function versionData(string $versionPath): ?array
    {
        return $versionPath === '' ? null : $this->versionRepository?->findBuildData($versionPath);
    }

    /**
     * Dane kompilacji (cmd.sh, status.log, error.log): najpierw baza, potem plik w katalogu wersji.
     * Po zapisie w bazie app:build:set-status usuwa pliki — na dysku zostają tylko pliki firmware.
     */
    private function buildData(string $versionPath, string $file): ?string
    {
        $data = $this->versionData($versionPath);
        $value = match ($file) {
            BuildDataReader::BUILD_SCRIPT => $data['buildScript'] ?? null,
            BuildDataReader::STATUS_LOG => $data['statusLog'] ?? null,
            default => $data['errorLog'] ?? null,
        };
        if($value !== null || $versionPath === '') {
            return $value;
        }
        $path = DATA_DIR . '/' . $versionPath . '/' . $file;

        return file_exists($path) ? (string) file_get_contents($path) : null;
    }

    /**
     * Czy kompilacja wersji zakończyła się błędem: status w bazie albo (starsze kompilacje) error.log na dysku.
     */
    private function hasBuildError(string $versionPath): bool
    {
        if($versionPath === '') {
            return false;
        }

        return ($this->versionData($versionPath)['status'] ?? null) === 'error'
            || file_exists(DATA_DIR . '/' . $versionPath . '/' . BuildDataReader::ERROR_LOG);
    }

    /**
     * Zapisane zamówienie (do rekompilacji na nowej wersji GUI): baza, a zapasowo dawny plik metas/.
     */
    private function storedBuild(string $hash): ?Build
    {
        return Hash::getFromMetaFile($hash)?->build;
    }

    public function getError(string $hash = ''): string
    {
        if(empty($hash)) {
            return '';
        }
        $hash = str_replace('..', '', $hash);
        $log = $this->buildData($this->finishedVersionPath($hash), BuildDataReader::ERROR_LOG);
        if($log !== null) {
            // Log zawiera m.in. dane z zamówienia (definicję płytki) — wyświetlany jako tekst, nie HTML
            return Fragments::log($log);
        }
        return '';
    }

    public function getUpdate(string $hash = '', string $ver = ''): string
    {
        if(empty($hash) || empty($ver)) {
            return 'UNKNOWN';
        }
        // Tryb bez źródeł — urządzenie dostaje „brak aktualizacji” zamiast zlecenia kompilacji
        if(!SourceMode::current()->isReady(DATA_DIR)) {
            return 'NONE';
        }
        $hash = str_replace('..', '', $hash);
        $entity = $this->firmwareBuildRepository?->findByHash($hash);
        // Bieżąca (gotowa) wersja z bazy, zapasowo symlink — zamiast symlinks/<hash>
        $current = $this->currentVersionPath($hash);
        if($current !== '' || file_exists(DATA_DIR . '/metas/' . $hash) || $entity !== null) {
            // Urządzenie zna tylko wersję firmware (G) — zmiana samego builder.json lub buildera nie jest dla niego
            // aktualizacją
            if(GUI_VERSION == $ver) {
                return 'NONE';
            }
            elseif(!self::isCurrentVersionPath($current)) {
                $hashFile = Hash::getFromMetaFile($hash);
                if($hashFile !== null && $hashFile->build !== null) {
                    if($hashFile->build->isInvalid()) {
                        return 'ERROR';
                    }
                    $optionsHash = self::newVersionPath($hashFile, $hash);
                    if($this->hasBuildError($optionsHash)) {
                        return 'ERROR';
                    }
                    if(file_exists(DATA_DIR . '/' . $optionsHash . '/GUI-Generic.ino.bin')) {
                        return 'READY';
                    }
                    if(!file_exists(DATA_DIR . '/' . str_replace('/', '_', $optionsHash) . '.sh') && !file_exists(
                            DATA_DIR . '/' . str_replace('/', '_', $optionsHash) . '.sh.run'
                        )) {
                        /** @var Build $prevBuild */
                        $prevBuild = $hashFile->build;
                        $prevBuild->injectRepositories($this->firmwareBuildRepository, $this->counterRepository, $this->versionRepository);
                        $prevBuild->setOptionsHash($optionsHash);
                        // Zamówienie przez PlatformIO, a tryb już go nie udostępnia — jak tryb bez źródeł
                        if($prevBuild->platformioUnavailable()) {
                            return 'NONE';
                        }
                        $prevBuild->setBuildSource(BuildSource::DEVICE_UPDATE);
                        $prevBuild->buildBin();
                    }
                    return 'WAIT';
                }
                else {
                    return 'UNKNOWN';
                }
            }
            elseif($this->hasBuildError($current)) {
                return 'ERROR';
            }
            else {
                return 'READY';
            }
        }
        else {
            return 'UNKNOWN';
        }
    }

    public function getManifest(string $hash = ''): ?string
    {
        if(empty($hash)) {
            return null;
        }
        $current = $this->currentVersionPath($hash);
        if($current === '') {
            return null;
        }
        $dir = DATA_DIR . '/' . $current;
        $manifest = [
            'name' => 'GUI-Generic',
            'version' => 'GG v.' . self::guiVersionOf($current),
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
        if(file_exists($dir . '/GUI-Generic.merged.bin') || file_exists($dir . '/partitions.bin')) {
            $cmd = nl2br($this->buildData($current, BuildDataReader::BUILD_SCRIPT) ?? '');
            // Rodzina układu dla ESP Web Tools (ESP32, ESP32-C3…) i adres bootloadera — z płytki zamówienia
            $matchBoard = [];
            $fqbn = preg_match('/-b ([a-z0-9_]+:[a-z0-9_]+:[a-z0-9_]+)/i', $cmd, $matchBoard) === 1 ? $matchBoard[1] : '';
            $socLabel = $fqbn !== '' ? Soc::label(BoardCatalog::current()->soc($fqbn)) : '';
            $mode = $socLabel !== '' ? $socLabel : 'ESP32';
            $manifest['name'] .= ' ' . $mode;
            $manifest['builds'][0]['chipFamily'] = $mode;
            if(file_exists($dir . '/GUI-Generic.merged.bin')) {
                $offset = 0;
                $manifest['builds'][0]['parts'][0] = [
                    'path' => '?binaries=' . $hash . '/GUI-Generic.merged.bin',
                    'offset' => $offset,
                ];
            }
            elseif(file_exists($dir . '/partitions.bin')) {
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
    public function getBinariesFilePath(string $hash): ?string
    {
        $request = FirmwareRequest::parseBinary($hash);
        $current = $request !== null ? $this->currentVersionPath($request['hash']) : '';
        if($request === null || $current === '') {
            return null;
        }

        return FirmwareRequest::fileInDataDir(DATA_DIR, DATA_DIR . '/' . $current . '/' . $request['file']);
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
            $this->incrementCounter('downloaded');
            $this->incrementCounter('installed');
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
                $detail = $this->buildData($this->optionsHash, BuildDataReader::STATUS_LOG);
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
                $script = $this->buildData($this->linkedVersionPath($hash), BuildDataReader::BUILD_SCRIPT);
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
                    $mode = self::esp32FileTag($cmd);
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
                elseif(self::esp32Fqbn($cmd) !== null) {
                    if(file_exists(DATA_DIR . '/symlinks/' . $hash . '/partitions.bin')) {
                        $contentType = 'application/zip';
                        $filenameBin = $fileNameOut;
                        $fileNameOut .= '.zip';
                        $fileName = DATA_DIR . '/symlinks/' . $hash . '/' . $fileNameOut;
                        $this->makeEsp32Zip(DATA_DIR . '/symlinks/' . $hash, $fileName, $filenameBin, $cmd);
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
                $this->incrementCounter('downloaded');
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
        if($fqbn === null) {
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
        if(file_exists($zipFile)) {
            $existing = new ZipArchive();
            $current = false;
            if($existing->open($zipFile) === true) {
                $current = $existing->getFromName('README.txt') === $readme;
                $existing->close();
            }
            if($current) {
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
        if(preg_match('/merge_bin .*?--flash_size (\d+)MB (0x[0-9a-f]+) /i', $cmd, $match) === 1) {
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
    public function prepareFirmwareDownload(string $hash, string $type = ''): ?array
    {
        if(empty($hash)) {
            return null;
        }
        $hash = str_replace('..', '', $hash);
        // Bieżąca (gotowa) wersja z bazy, zapasowo symlink — zamiast symlinks/<hash>
        $current = $this->currentVersionPath($hash);
        if($current === '') {
            return null;
        }
        $dir = DATA_DIR . '/' . $current;
        if(!self::isCurrentVersionPath($current)) {
            // Pobranie starszej wersji zleca rekompilację na bieżącą wersję GUI; teraz wydawana jest dotychczasowa
            $hashFile = Hash::getFromMetaFile($hash);
            $prevBuild = $hashFile?->build;
            if($hashFile !== null && $prevBuild !== null) {
                $prevBuild->injectRepositories($this->firmwareBuildRepository, $this->counterRepository, $this->versionRepository);
                $prevBuild->setOptionsHash(self::newVersionPath($hashFile, $hash));
                $prevBuild->setBuildSource(BuildSource::DOWNLOAD);
                $prevBuild->buildBin();
            } else {
                return null;
            }
        }
        $fileName = $dir . '/GUI-Generic.ino.bin';
        $fileNameOut = basename($fileName);
        if(!file_exists($fileName)) {
            return null;
        }
        $cmd = '';
        $script = $this->buildData($current, BuildDataReader::BUILD_SCRIPT);
        if($script !== null) {
            $cmd = nl2br($script);
            if(preg_match('/eesz=([^\s]+)/', $cmd, $m)) {
                $flashSize = '.m' . $m[1];
            } else {
                $flashSize = '';
            }
            if(preg_match('/\/gv([^\/]+)/', $cmd, $m)) {
                $version = '.v' . $m[1];
            } else {
                $version = '';
            }
            // Tryb w nazwie pliku (.test, .fork, .fork-test) — tryb główny bez oznaczenia
            $test = preg_match('#/(fork-test|fork|test)/bv#', $cmd, $m) ? '.' . $m[1] : '';
            $board = '';
            if(preg_match('/BOARD_NAME\s*([^<]+)</', $cmd, $m) && !empty(trim($m[1]))) {
                $board .= '.' . str_replace(' ', '_', $m[1]);
            }
            if(preg_match('/JSON_DEFINITION\s*([^<]*?)</', $cmd, $m) && !empty(trim($m[1]))) {
                $board .= '.json';
            }
            if(preg_match('/TEMPLATE_JSON\s*([^<]*?)</', $cmd, $m) && !empty(trim($m[1]))) {
                $board .= '.tmpl';
            }
            $language = preg_match("/DUI_LANGUAGE=\"([^\"]+)\"/", $cmd, $m) ? '.' . $m[1] : '';
            $mode = self::esp32FileTag($cmd);
            $fileNameOut = str_replace('.ino.', "{$mode}{$version}{$test}{$board}{$flashSize}{$language}.", $fileNameOut);
            $fileNameOut = str_replace(',xtal=160', '.fCPU160', $fileNameOut);
            $fileNameOut = str_replace(',BoardModel=', '.bm', $fileNameOut);
        }
        $contentType = 'application/octet-stream';
        if($type === 'gz') {
            $contentType = 'application/x-gzip';
            $filenameBin = $fileName;
            $fileNameOut .= '.gz';
            $fileName = $dir . '/' . $fileNameOut;
            if(!file_exists($fileName)) {
                $fp = gzopen($fileName, 'w9');
                gzwrite($fp, (string) file_get_contents($filenameBin));
                gzclose($fp);
            }
        } elseif($type === 'bin') {
            // typ 'bin' — zwykły plik binarny bez dodatkowego przetwarzania
        } elseif(self::esp32Fqbn($cmd) !== null && file_exists($dir . '/partitions.bin')) {
            $contentType = 'application/zip';
            $filenameBin = $fileNameOut;
            $fileNameOut .= '.zip';
            $fileName = $dir . '/' . $fileNameOut;
            $this->makeEsp32Zip($dir, $fileName, $filenameBin, $cmd);
        }
        if(!file_exists($fileName)) {
            return null;
        }
        return ['path' => $fileName, 'filename' => $fileNameOut, 'content_type' => $contentType];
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
                && !$this->hasBuildError($this->optionsHash)
                && $startTime > time() - $timeout) {
                usleep(250000);
            }
            if(file_exists(DATA_DIR . '/' . $this->optionsHash . '/GUI-Generic.ino.bin')) {
                sleep(5);
                $this->getBin();
            }
            elseif($this->hasBuildError($this->optionsHash)) {
                // coś poszło nie tak :(
                $error = $this->buildData($this->optionsHash, BuildDataReader::ERROR_LOG) ?? '';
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
            $this->markInvalid($symlink);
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
        $commit = SourceCommit::forOrder($mode, DATA_DIR, self::guiVersionOf($this->optionsHash));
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
        $buildFlags = $this->buildFlags();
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
            $table = $this->partitionTable();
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
        // Zadanie przejmuje automation (zmiana nazwy na .run przed uruchomieniem); tu tylko dla zgodności ze starszym
        // skryptem kolejki
        $cmd = "#!/bin/bash
[ -f {$sh} ] && mv {$sh} {$sh}.run
# Źródła zamówienia: commit rozpakowany przez kolejkę; bez niego (zadanie sprzed zmiany, błąd rozpakowania) —
# bieżące źródła trybu
ZRODLA_COMMIT={$commit}
ZRODLA={$snapshot}
[ -d \"\${ZRODLA}/src\" ] || ZRODLA={$sourceDir}";
        if($this->testMode) {
            $cmd .= "
rm -rf {$output}";
        }
        $cmd .= "
cp -r \${ZRODLA}/src " . GUI_GENERIC . "_{$hash}
cp -r \${ZRODLA}/lib " . GUI_GENERIC . "_{$hash}/libraries{$partitionsCopy}
cd " . GUI_GENERIC . "_{$hash}
if [ -f \"" . GUI_GENERIC . "_{$hash}/GUI-Generic.ino\" ]; then
	mv " . GUI_GENERIC . "_{$hash}/GUI-Generic.ino " . GUI_GENERIC . "_{$hash}/GUI-Generic_{$hash}.ino
elif [ -f \"" . GUI_GENERIC . "_{$hash}/main.cpp\" ]; then
	mv " . GUI_GENERIC . "_{$hash}/main.cpp " . GUI_GENERIC . "_{$hash}/GUI-Generic_{$hash}.ino
fi
" . CompileLimit::jobsShell(Settings::getInt('compile.jobs'), DATA_DIR) . "
arduino-cli compile --no-color --quiet --clean -e --jobs \${JOBS} " . ($ggLibs ? "--library \"$ggLibs\" " : '') . "--libraries \"" . GUI_GENERIC . "_{$hash}/libraries\" -b {$fqbn}{$properties} --output-dir {$output} . > status.log 2>error.log
EXIT_CODE=$?
" . PartitionTable::imageSizeCheck("{$output}/GUI-Generic_{$hash}.ino.bin", "{$output}/GUI-Generic_{$hash}.ino.partitions.bin") . "
echo xxxxxxxxxxxxxxxxxx
echo OUTPUT {$output}
echo BOARD {$this->board}
echo BOARD_NAME {$this->boardName}
echo TEMPLATE_JSON {$this->jsonBoard}
echo JSON_DEFINITION {$this->jsonDefinition}
echo OPTIONS {$buildFlags}
if [ \${EXIT_CODE} -ne 0 ]
then
	mkdir -p {$output}
	# Obraz za duży na partycję aplikacji — pliki kompilacji nie mogą zostać w katalogu wersji
	rm -f {$output}/GUI-Generic_{$hash}.ino.*
	# Komunikaty kompilatora trafiają na stdout (status.log) — bez nich error.log zawierał tylko „exit status 1”
	if [ -f \"status.log\" ] || [ -f \"error.log\" ]; then
		cat status.log error.log > error.full.log 2>/dev/null
		mv error.full.log error.log
	fi
	if [ -f \"error.log\" ]; then
		sed 's#/root/##g' -i error.log
		sed 's#" . DATA_DIR . "/code/##g' -i error.log
		cat error.log
		echo xxxxxxxxxxxxxxxxxx >> error.log
		echo BOARD {$this->board} >> error.log
		echo BOARD_NAME {$this->boardName} >> error.log
		echo TEMPLATE_JSON {$this->jsonBoard} >> error.log
		echo JSON_DEFINITION {$this->jsonDefinition} >> error.log
		echo OPTIONS {$buildFlags} | fold -s -w160 >> error.log
		mv error.log {$output}/
	fi
else
	if [ -f \"{$output}/GUI-Generic_{$hash}.ino.bin\" ]; then
		rm -f {$output}/GUI-Generic_{$hash}.ino.elf {$output}/GUI-Generic_{$hash}.ino.map
		if [ -f \"{$output}/GUI-Generic_{$hash}.ino.partitions.bin\" ]; then
			mv {$output}/GUI-Generic_{$hash}.ino.partitions.bin {$output}/partitions.bin
			cp " . ESP32_BOOTAPP0_FILE . " {$output}/" . ESP32_BOOTAPP0 . ".bin
			if [ -f \"{$output}/GUI-Generic_{$hash}.ino.bootloader.bin\" ]; then
				mv {$output}/GUI-Generic_{$hash}.ino.bootloader.bin {$output}/bootloader.bin
			fi
			if [ -f \"{$output}/GUI-Generic_{$hash}.ino.merged.bin\" ]; then
				mv {$output}/GUI-Generic_{$hash}.ino.merged.bin {$output}/GUI-Generic.compact.bin
			fi
		fi
		mv {$output}/GUI-Generic_{$hash}.ino.bin {$output}/GUI-Generic.ino.bin
		if [ -f \"{$output}/partitions.bin\" ]; then
			# esptool z zainstalowanego rdzenia ESP32 (wersja z katalogu płytek; zapasowo najnowsza na dysku)
			ESPTOOL_DIR=\"{$esptoolDir}\"
			[ -d \"\${ESPTOOL_DIR}\" ] || ESPTOOL_DIR=\$(ls -d " . ARDUINO_DATA_DIR . "/packages/esp32/tools/esptool_py/*/ | sort -V | tail -1)
			ESPTOOL=\"\${ESPTOOL_DIR%/}/esptool\"
			[ -x \"\${ESPTOOL}\" ] || ESPTOOL=\"\${ESPTOOL_DIR%/}/esptool.py\"
			\"\${ESPTOOL}\" --chip {$mcu} merge_bin -o {$output}/GUI-Generic.merged.bin --flash_mode dio --flash_freq 80m --flash_size {$flashSize} {$offset} {$output}/bootloader.bin 0x8000 {$output}/partitions.bin 0xe000 {$output}/boot_app0.bin 0x10000 {$output}/GUI-Generic.ino.bin
		fi
	fi
    if [ -f \"status.log\" ]; then
	    cat status.log
	    echo \"GUID: " . Guid::format($symlink, true) . "\" > status.log
";
        if($this->jsonDefinition) {
            $cmd .= "	echo '' >> status.log
	    echo 'JSON definition:' >> status.log
	    echo '{$this->jsonDefinition}' >> status.log
";
        }
        $cmd .= "	mv status.log {$output}/
    fi
fi
if [ -f \"{$sh}.run\" ]; then
	mv {$sh}.run {$output}/cmd.sh
fi
rm -rf " . GUI_GENERIC . "_{$hash} {$snapshot}
chmod -R 777 " . dirname($output, 2) . "
echo xxxxxxxxxxxxxxxxxx
";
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
        if($this->firmwareBuildRepository === null) {
            file_put_contents(DATA_DIR . "/metas/{$symlink}", $serialized);
        }
        $this->saveMetaToDb($symlink, $serialized);
        $this->incrementCounter('generated');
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
     * Zapisane zamówienie, gdy formularz ponawia je przez GUID.
     */
    private function storedForGuid(): ?Build
    {
        if(($_POST['board'] ?? '') !== 'GUID_DEFINED') {
            return null;
        }
        $guid = is_string($_POST['guid_definition'] ?? null) ? $_POST['guid_definition'] : '';
        $guid = strtolower(str_replace('-', '', trim($guid)));
        if(preg_match('/^[0-9a-f]{32}$/', $guid) !== 1) {
            return null;
        }

        return Hash::getFromMetaFile($guid)?->build;
    }

    /**
     * Ponowienie przez GUID bez zmiany parametrów zachowuje GUID zamówienia, także gdy zmienił się sposób jego
     * liczenia (zamówienia sprzed 2026-03-07 liczone z pustą definicją JSON zamiast '""', taktowanie w FQBN
     * zamówień ESP32 przed poprawką). Inne opcje albo inny język strony dają nowe zamówienie — to inne firmware.
     */
    private function keepStoredGuid(Build $stored): void
    {
        $storedGuid = basename($stored->optionsHash);
        if($storedGuid === basename($this->optionsHash)) {
            return;
        }
        $same = $stored->options === $this->options
            && self::comparableBoard($stored->board) === self::comparableBoard($this->board)
            && $stored->jsonBoard === $this->jsonBoard
            && self::comparableJson($stored->jsonDefinition) === self::comparableJson($this->jsonDefinition)
            && $stored->hashUrl === $this->hashUrl
            && Languages::orderLanguage($stored->optionsHash) === Languages::firmwareLanguage();
        if($same) {
            $this->optionsHash = dirname($this->optionsHash) . '/' . $storedGuid;
        }
    }

    private static function comparableBoard(string $board): string
    {
        return str_starts_with($board, 'esp8266:') ? $board : str_replace(',xtal=160', '', $board);
    }

    private static function comparableJson(string $jsonDefinition): string
    {
        return $jsonDefinition === '' ? '""' : $jsonDefinition;
    }

    /**
     * Czy rozmiar pamięci pochodzi z innego układu niż wybrana płytka: ESP8266 ma opcję „eesz”, ESP32
     * „PartitionScheme”. Taka para daje FQBN odrzucane przez arduino-cli („invalid option”). Z katalogiem płytek
     * także rozmiar, którego rdzeń dla tej płytki nie ma (np. ESP8285 z 4 MB).
     */
    public static function invalidFlashSize(string $board, string $flashSize, ?BoardCatalog $catalog = null): bool
    {
        if($board === '' || $flashSize === '') {
            return false;
        }

        return (str_starts_with($board, 'esp32:') && str_starts_with($flashSize, 'eesz='))
            || (str_starts_with($board, 'esp8266:') && str_starts_with($flashSize, 'PartitionScheme='))
            || $catalog?->coreHasFlashSize(BoardCatalog::baseFqbn($board), $flashSize) === false;
    }

    /**
     * Zamówienie nie do skompilowania: rozmiar pamięci z innego układu albo spoza rdzenia, brak partycji OTA
     * albo tabeli partycji.
     */
    public function isInvalid(): bool
    {
        // Opcja z innego układu nie unieważnia zapisanego zamówienia — buildFlags() ją pomija (formularz jej nie przyjmie)
        return self::invalidFlashSize($this->board, $this->flash_size, BoardCatalog::current())
            || $this->otaUnavailable() || $this->missingPartitionTable() || $this->partitionBlockedOptions() !== [];
    }

    /**
     * Tabela partycji zamówienia: tabela firmware ze źródeł trybu zamówienia albo schemat rdzenia z katalogu płytek.
     */
    private function partitionTable(): ?PartitionTable
    {
        $file = PartitionDeclarations::fileFromFlashSize($this->board);
        if($file === null) {
            return BoardCatalog::current()->partition($this->board);
        }

        return PartitionTable::fromFile(DATA_DIR . '/github/' . SourceMode::fromOrderPath($this->optionsHash)->directory() . "/partitions/{$file}.csv");
    }

    /**
     * Aktualizacja przez sieć bez partycji OTA w tabeli — firmware nie miałby dokąd zapisać nowej wersji.
     */
    private function otaUnavailable(): bool
    {
        return in_array(PartitionTable::OTA_OPTION, $this->options, true) && $this->partitionTable()?->ota === false;
    }

    /**
     * @return list<string> opcje zamówienia niedostępne z jego pamięcią FLASH (pole „partitions” w builder.yaml)
     */
    private function partitionBlockedOptions(): array
    {
        return Options::get()->getPartitionRules()->unsupported($this->options, $this->board);
    }

    /**
     * Tabela partycji firmware usunięta ze źródeł — bez niej powstałby firmware z domyślną tabelą płytki.
     */
    private function missingPartitionTable(): bool
    {
        return PartitionDeclarations::fileFromFlashSize($this->board) !== null && $this->partitionTable() === null;
    }

    /**
     * @return list<string> opcje zamówienia niedostępne na układzie płytki (pole „soc” w builder.json)
     */
    private function unsupportedOptions(): array
    {
        return Options::get()->getSocRules()->unsupported($this->options, BoardCatalog::current()->soc($this->board));
    }

    /**
     * Flagi kompilacji bez opcji niedostępnych na układzie płytki — zamówienie sprzed ograniczenia opcji do układów
     * (np. SUPLA_MQTT_SETTINGS tylko ESP32) kompiluje się bez niej, zamiast kończyć się błędem przy aktualizacji.
     * Polskie zamówienia sprzed 2026-10-06 nie mają flagi UI_LANGUAGE — dostają język z segmentu ścieżki.
     */
    private function buildFlags(): string
    {
        $flags = $this->flags;
        foreach($this->unsupportedOptions() as $option) {
            $flags = (string) preg_replace('/ -D' . preg_quote($option, '/') . '(?=\\s|$)/', '', $flags);
        }
        if(!str_contains($flags, '-DUI_LANGUAGE=')) {
            $flags .= " '-DUI_LANGUAGE=\"" . Languages::orderLanguage($this->optionsHash) . "\"'";
        }

        return $flags;
    }

    /**
     * Oznacza zamówienie jako nieprawidłowe — kompilacja nigdy się nie uda, więc nie wraca do kolejki.
     */
    private function markInvalid(string $symlink): void
    {
        $entity = $this->firmwareBuildRepository?->findByHash($symlink);
        if($entity === null) {
            return;
        }
        $entity->setStatus(self::STATUS_INVALID);
        $this->firmwareBuildRepository->save($entity);
    }

    private function saveMetaToDb(string $symlink, string $serialized): void
    {
        if ($this->firmwareBuildRepository === null) {
            return;
        }
        $builderVer = defined('BUILDER_PATH_VERSION') ? BUILDER_PATH_VERSION : '';
        $guiVer     = defined('GUI_VERSION') ? GUI_VERSION : '';
        // Język ze ścieżki wersji (dawne zamówienia przy rekompilacji zachowują swój segment języka)
        $lang       = OrderPath::parse($this->optionsHash)->lang ?? Languages::firmwareLanguage();

        // Master record — jeden per zestaw opcji firmware
        $existing = $this->firmwareBuildRepository->findByHash($symlink);
        $entity = $existing ?? new FirmwareBuildEntity();
        $entity->setHash($symlink)
            ->setHashUrl($this->optionsHash)
            ->setStatus('wait')
            ->setBuilderVer($builderVer)
            ->setGuiVer($guiVer)
            ->setLang($lang)
            ->setMode($this->mode)
            ->setBoard($this->board)
            ->setBoardModel($this->boardModel)
            ->setBoardName($this->boardName)
            ->setBoardVersion($this->boardVersion)
            ->setJsonBoard($this->jsonBoard)
            ->setJsonDefinition($this->jsonDefinition)
            ->setFlashSize($this->flash_size)
            ->setFcpu($this->fCPU)
            ->setFlags($this->flags)
            ->setConfigOption($this->configOption)
            ->setTestMode($this->testMode)
            ->setOptions($this->options)
            ->setSerializedBuild($serialized);
        if ($existing === null) {
            // Nowe zamówienie: wiersza nie ma jeszcze w bazie, więc UPDATE licznika niczego by nie zmienił
            $entity->incrementCompilations();
        }
        $this->firmwareBuildRepository->save($entity, false);
        if ($existing !== null) {
            // Istniejące zamówienie: atomowy UPDATE — bezpieczny przy równoległych zamówieniach
            $this->firmwareBuildRepository->incrementCompilations($symlink);
        }

        // Wpis wersji — jeden per (hash, builder_ver, gui_ver, lang, test_mode)
        if ($this->versionRepository !== null) {
            $version = $this->versionRepository->findByHashAndVersion(
                $symlink, $builderVer, $guiVer, $lang, $this->testMode
            ) ?? new FirmwareBuildVersionEntity();
            $version->setHash($symlink)
                ->setBuild($entity)
                ->setBuilderVer($builderVer)
                ->setGuiVer($guiVer)
                ->setLang($lang)
                ->setTestMode($this->testMode)
                ->setPath($this->optionsHash)
                ->setStatus('wait')
                ->setBuildSource($this->buildSource)
                // Nowa kompilacja tej samej kombinacji — dane poprzedniego przebiegu są nieaktualne
                ->setErrorLog(null)
                ->setErrorSignature(null)
                ->setStatusLog(null)
                ->setBuildScript(null);
            $this->versionRepository->save($version, false);
        }

        $this->firmwareBuildRepository->flush();
    }

    /**
     * Liczniki wydania pliku firmware: ogólne (counters) oraz zamówienia i wersji, z której pochodzi plik.
     * Pobranie ręczne (?firmware=) zwiększa „downloads”, instalacja (?binaries= — OTA i ESP Web Tools) także
     * „installs”. Wersja wynika ze ścieżki wydanego pliku (katalog wersji względem DATA_DIR).
     */
    public function countDownload(string $hash, string $filePath, bool $install): void
    {
        $this->incrementCounter('downloaded');
        if($install) {
            $this->incrementCounter('installed');
        }
        if($this->firmwareBuildRepository === null || $this->firmwareBuildRepository->findByHash($hash) === null) {
            return;
        }
        $this->firmwareBuildRepository->incrementDownloads($hash);
        if($install) {
            $this->firmwareBuildRepository->incrementInstalls($hash);
        }
        $dir = dirname($filePath);
        if($this->versionRepository === null || !str_starts_with($dir, DATA_DIR . '/')) {
            return;
        }
        $versionPath = substr($dir, strlen(DATA_DIR) + 1);
        $this->versionRepository->incrementDownloads($versionPath);
        if($install) {
            $this->versionRepository->incrementInstalls($versionPath);
        }
    }

    /**
     * Licznik statystyk (generated, downloaded, installed) — wyłącznie w tabeli counters.
     * Dawne pliki liczników w app_data nie są już aktualizowane (zapis bez blokady gubił wartości).
     */
    public function incrementCounter(string $name): void
    {
        $this->counterRepository?->increment($name);
    }

    /**
     * @param string $optionsHash
     */
    public function setOptionsHash($optionsHash): void
    {
        $this->optionsHash = $optionsHash;
    }
}
