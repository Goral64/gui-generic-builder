<?php

namespace App\Controller;

use App\EspWebTools\EspWebToolsVersion;
use App\Entity\DeviceRequestFailure;
use App\Monitoring\DeviceRequestLog;
use App\Platformio\PackageInstaller;
use App\Platformio\PioEnvironments;
use App\Repository\CounterRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Security\FirmwareRequest;
use App\Security\RecaptchaVerifier;
use App\Settings\Settings;
use arduino_cli\Board;
use arduino_cli\BoardCatalog;
use arduino_cli\Build;
use App\Firmware\FlashSizes;
use App\Firmware\GuidBoard;
use App\Firmware\JsonBoard;
use App\Firmware\Options;
use App\Firmware\OrderStore;
use arduino_cli\PartitionDeclarations;
use App\Firmware\PartitionTable;
use App\Firmware\Soc;
use arduino_cli\SocRules;
use App\Sources\Changelog;
use App\Sources\SourceMode;
use App\Sources\SourceUnavailablePage;
use App\Sources\SuplaDeviceVersion;
use App\View\Fragments;
use Config\Languages;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

use function arduino_cli\F;
use function array_map;
use function array_search;
use function defined;
use function explode;
use function implode;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function json_encode;
use function preg_match;
use function sprintf;
use function str_replace;
use function strtoupper;

use const ARDUINO_VERSION;

/**
 * Główny kontroler aplikacji — obsługuje stronę główną i wszystkie żądania firmware.
 */
class FirmwareController extends AbstractController
{
    public function __construct(
        private readonly Build $build,
        private readonly Board $board,
        private readonly FlashSizes $flashSizes,
        private readonly JsonBoard $jsonBoard,
        private readonly OrderStore $orders,
        /** @var \Closure(): Options — opcje czytane ze źródeł dopiero przy pierwszym użyciu */
        #[AutowireServiceClosure(Options::class)]
        private readonly \Closure $options,
        private readonly CounterRepository $counterRepository,
        private readonly FirmwareBuildVersionRepository $versionRepository,
        private readonly EspWebToolsVersion $espWebTools,
        private readonly RecaptchaVerifier $recaptcha,
        private readonly DeviceRequestLog $deviceRequests,
        private readonly PackageInstaller $platformioPackages,
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    /**
     * PlatformIO do wyboru w formularzu bieżącego trybu (compile.platformio_<tryb> i platformio.ini w źródłach):
     * wersja PlatformIO Core do nagłówka ('' — jeszcze nieodczytana); null — tylko arduino-cli.
     */
    private function platformioVersion(): ?string
    {
        $mode = SourceMode::current();
        if (!Settings::getBool(PioEnvironments::settingKey($mode)) || !is_file($mode->sourceDir($this->dataDir) . '/platformio.ini')) {
            return null;
        }

        return $this->platformioPackages->coreVersion();
    }

    /**
     * Tryb główny bez źródeł GUI-Generic (brak ustawień github.repository/github.branch albo repozytorium jeszcze
     * niesklonowane): formularz i nowe zamówienia niedostępne. Pobieranie gotowych firmware działa dalej.
     * Tryby poboczne obsługuje App\EventSubscriber\SourceModeSubscriber (404 / 503).
     */
    private function sourceUnavailable(): ?Response
    {
        $mode = SourceMode::current();
        if($mode !== SourceMode::Main || $mode->isReady($this->dataDir)) {
            return null;
        }

        return SourceUnavailablePage::response($mode->unavailableReason($this->dataDir), Languages::getCurrentLanguage());
    }

    // ── Strona główna ──────────────────────────────────────────────────────

    public function index(Request $request): Response
    {
        if(($unavailable = $this->sourceUnavailable()) !== null) {
            return $unavailable;
        }
        $options    = ($this->options)();
        $jsonBoards = JsonBoard::get();
        $defaultBoard      = BoardCatalog::current()->defaultBoard();
        $defaultFlash      = BoardCatalog::current()->defaultFlashSize();
        $defaultFlashSizes = BoardCatalog::current()->flashSizes($defaultBoard);
        $lang       = Languages::getCurrentLanguage();

        // Przygotowanie listy JSON boards z odkodowanymi nazwami
        $jsonBoardsList = [];
        if (!empty($jsonBoards)) {
            foreach ($jsonBoards->getAvailable() as $key => $boardJson) {
                $decoded = json_decode($boardJson);
                $jsonBoardsList[] = ['key' => $key, 'name' => $decoded->NAME ?? $key];
            }
        }

        // Parametry PayPal locale
        $paypalLang   = $lang === 'en' ? 'EN' : strtoupper(Languages::flag($lang));
        $paypalLocale = $lang === 'en' ? 'en_US' : $lang . '_' . $paypalLang;

        $platformioVersion = $this->platformioVersion();
        $frameworks = $this->platformioPackages->frameworkVersions();

        return $this->render('page/index.html.twig', [
            'guiVersion'          => defined('GUI_VERSION') ? GUI_VERSION : '',
            // Link do listy zmian tylko, gdy źródła trybu mają CHANGELOG.md
            'hasChangelog'        => defined('GUI_SOURCE_DIR') && Changelog::exists(GUI_SOURCE_DIR),
            'builderVersion'      => defined('BUILDER_VERSION') ? BUILDER_VERSION : '',
            'boardVersion'        => defined('BOARD_VERSION') ? BOARD_VERSION : '',
            'board32Version'      => defined('BOARD32_VERSION') ? BOARD32_VERSION : '',
            'arduinoVersion'      => defined('ARDUINO_VERSION') ? ARDUINO_VERSION : '',
            'platformioVersion'   => $platformioVersion,
            // Rdzenie Arduino używane przez PlatformIO — nagłówek pokazuje je po wybraniu tego kompilatora
            'platformioBoardVersion'   => $platformioVersion !== null ? implode(', ', $frameworks['esp8266']) : '',
            'platformioBoard32Version' => $platformioVersion !== null ? implode(', ', $frameworks['esp32']) : '',
            'suplaDeviceVersion'      => defined('GUI_SOURCE_DIR') ? SuplaDeviceVersion::fromSourceDir(GUI_SOURCE_DIR, BoardCatalog::current()->soc($defaultBoard) ?: null) : null,
            'espWebToolsVersion'      => $this->espWebTools->version() ?? '',
            'baseUrl'             => BASEURL,
            'isProduction'        => defined('PRODUCTION') && PRODUCTION,
            'isTest'              => defined('TEST') && TEST,
            'isFork'              => defined('FORK') && FORK,
            // Płytka i pamięć domyślna z katalogu płytek (ustawienia panelu; zapasowo ESP8266 1 MB)
            'board'               => $defaultBoard,
            'boardLabel'          => (string) array_search($defaultBoard, array_map(static fn(array $board): string => $board['id'], BoardCatalog::current()->formBoards()), true),
            'boardFlashSize'      => $defaultFlash,
            'boardFlashSizeLabel' => (string) array_search($defaultFlash, $defaultFlashSizes, true),
            'lang'                => $lang,
            'paypalLang'          => $paypalLang,
            'paypalLocale'        => $paypalLocale,
            'supportedLangs'      => Languages::SUPPORTED_LANGUAGES,
            'firmwareLang'        => Languages::firmwareLanguage(),
            'options'             => $options,
            'jsonBoardsList'      => $jsonBoardsList,
            'boards'              => Board::getBoards(),
            'flashSizes'          => $defaultFlashSizes,
            'flashSizesWithoutOta' => BoardCatalog::current()->flashSizesWithoutOta($defaultBoard),
            'boardCpu'            => Board::getBoardCpu($defaultBoard),
            'generated'           => $this->counterRepository->getValue('generated'),
            'downloaded'          => $this->counterRepository->getValue('downloaded'),
            'config'              => [
                'submitUrl'        => BASEURL,
                'langUrl'          => BASEURL . '?lang=',
                // Tryb strony i GUID z adresu (?guid=) — formularz wczytuje wtedy płytkę zamówienia; GUID z innego
                // trybu przenosi na stronę tamtego trybu
                'mode'             => SourceMode::current()->value,
                'guid'             => preg_match('/^[0-9a-fA-F-]{32,36}$/', $request->query->getString('guid')) === 1
                    ? $request->query->getString('guid') : '',
                'recaptchaSiteKey' => $this->recaptcha->siteKey(),
                'recaptchaEnabled' => $this->recaptcha->isEnabled(),
                'labels'           => [
                    'generuj'           => F('form.generate'),
                    'generuje'          => F('form.generating'),
                    'error'             => F('request.server_error'),
                    'unknownError'      => F('request.unknown_error'),
                    'copyLinkOk'        => F('build.copy_link_ok'),
                    'alertTitle'        => F('form.alert_title'),
                ],
            ],
            'checkboxRules' => [
                'alertOff' => $options->getAlertOff(),
                'alertOn'  => $options->getAlertOn(),
                'depOff'   => $options->getDepOff(),
                'depOn'    => $options->getDepOn(),
                'depRel'   => $options->getDepRel(),
                'depOpt'   => $options->getDepOpt(),
                'soc'      => $this->socRulesForJs($options),
                // Pamięć bez partycji OTA (pozycja listy z data-ota="0") blokuje aktualizację przez sieć
                'ota'      => [
                    'option' => PartitionTable::OTA_OPTION,
                    'reason' => F('form.no_ota_partition'),
                ],
                // Opcje dostępne tylko z wybranymi tabelami partycji firmware (np. Zigbee)
                'partitions' => $this->partitionRulesForJs($options),
            ],
        ]);
    }


    // ── AJAX (POST /) ──────────────────────────────────────────────────────

    public function handleAjax(Request $request): Response
    {
        if(($unavailable = $this->sourceUnavailable()) !== null) {
            return $unavailable;
        }
        if($this->hasInvalidBoard($request)) {
            return new JsonResponse([
                'error'   => F('request.invalid_board'),
                'details' => '',
            ]);
        }
        if($this->hasInvalidFlashSize($request)) {
            return new JsonResponse([
                'error'   => F('request.invalid_flash'),
                'details' => '',
            ]);
        }
        if($request->request->get('board') === 'JSON_DEFINED'
            && JsonBoard::nameTooLong($request->request->getString('json_definition'))) {
            return new JsonResponse([
                'error'   => F('request.invalid_params'),
                'details' => F('json_board.name_too_long', ['max' => JsonBoard::NAME_MAX]),
            ]);
        }
        if($this->hasInvalidGuiParameters($request)) {
            return new JsonResponse([
                'error'   => F('request.invalid_params'),
                'details' => '',
            ]);
        }
        if($request->request->has('checkbox')) {
            $validationError = $this->validateCheckboxOptions($request);
            if($validationError !== null) {
                return new JsonResponse([
                    'error'   => F('request.invalid_options', ['options' => $validationError]),
                    'details' => '',
                ]);
            }
        }

        // Żądanie budowania: z tokenem reCAPTCHA albo, gdy ochrona jest wyłączona, ze znacznikiem „build”
        $captchaToken = (string) $request->request->get('g-recaptcha-response', '');
        if($captchaToken !== '' || (!$this->recaptcha->isEnabled() && $request->request->has('build'))) {
            if(!$this->recaptcha->verify($captchaToken, $request->getClientIp())) {
                return new JsonResponse([
                    'error'   => F('request.no_captcha'),
                    'details' => '',
                ]);
            }
            // Build::build() → makeBin() → echo JSON + exit
            ob_start();
            $this->build->build();
            return new Response((string) ob_get_clean(), Response::HTTP_OK, ['Content-Type' => 'application/json']);
        }

        if($request->request->has('action')) {
            return $this->handleAction($request);
        }

        return new JsonResponse([
            'error'   => F('request.timeout'),
            'details' => '',
        ]);
    }

    // ── Sprawdzenie statusu aktualizacji (?firmware=hash&ver=X lub ?update_gz=hash&ver=X) ──

    public function updateStatus(Request $request): Response
    {
        $hash = $request->query->get('firmware') ?? $request->query->get('update_gz', '');
        $ver  = $request->query->get('ver', '');
        if(!FirmwareRequest::isHash($hash)) {
            return new Response('UNKNOWN');
        }

        $status = $this->build->getUpdate($hash, $ver);
        $this->deviceRequests->record($hash, $ver, $status);

        return new Response($status);
    }

    // ── Wyświetlenie błędu kompilacji (?firmware=hash&error) ───────────────

    public function showError(Request $request): Response
    {
        $hash = $request->query->get('firmware', '');
        if(!FirmwareRequest::isHash($hash)) {
            return new Response('');
        }
        $html = $this->build->getError($hash);

        // Plik usuwa app:maintenance:clear-errors — pełny log jest też w bazie (zapisany tuż po kompilacji)
        if ($html === '') {
            foreach ($this->versionRepository->findAllForHash($hash) as $version) {
                if ($version->getErrorLog() !== null) {
                    $html = Fragments::log($version->getErrorLog());
                    break;
                }
            }
        }

        return new Response($html);
    }

    // ── Manifest JSON dla ESP Web Tools (?manifest=hash) ──────────────────

    public function manifest(Request $request): Response
    {
        $hash = $request->query->get('manifest', '');
        $json = FirmwareRequest::isHash($hash) ? $this->build->getManifest($hash) : null;

        if($json === null) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        return new Response($json, Response::HTTP_OK, [
            'Content-Type'  => 'application/json',
            'Expires'       => '0',
            'Cache-Control' => 'must-revalidate',
            'Pragma'        => 'public',
        ]);
    }

    // ── Pliki binarne dla OTA i ESP Web Tools (?binaries=hash/plik.bin) ───

    public function binaries(Request $request): Response
    {
        $hash = $request->query->get('binaries', '');
        $path = $this->build->getBinariesFilePath($hash);

        if($path === null) {
            return new Response('');
        }

        // Instalacja (OTA, ESP Web Tools) — liczona na pliku firmware, nie na bootloaderze i partycjach
        if(str_contains($path, '/GUI-Generic')) {
            $this->orders->countDownload(explode('/', (string) $hash)[0], $path, true);
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', 'application/octet-stream');
        $response->headers->set('Expires', '0');
        $response->headers->set('Cache-Control', 'must-revalidate');
        $response->headers->set('Pragma', 'public');

        return $response;
    }

    // ── Pobieranie firmware (?firmware=hash lub ?firmware=hash&type=gz/bin) ─

    public function download(Request $request): Response
    {
        $hash = $request->query->get('firmware', '');
        $type = $request->query->get('type', '');

        if(!in_array($type, ['gz', 'bin', ''], true) || !FirmwareRequest::isHash($hash)) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        $data = $this->build->prepareFirmwareDownload($hash, $type);

        if($data === null) {
            $this->deviceRequests->record($hash, '', DeviceRequestFailure::RESULT_NO_FILE);
            return new Response('');
        }

        $this->orders->countDownload($hash, $data['path'], false);

        $response = new BinaryFileResponse($data['path']);
        $response->headers->set('Content-Type', $data['content_type']);
        $response->headers->set('Expires', '0');
        $response->headers->set('Cache-Control', 'must-revalidate');
        $response->headers->set('Pragma', 'public');
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $data['filename']
        );

        return $response;
    }

    // ── Pobieranie firmware jako .gz (?firmware_gz=hash) ──────────────────

    public function downloadGz(Request $request): Response
    {
        $hash = $request->query->get('firmware_gz', '');
        if(!FirmwareRequest::isHash($hash)) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }
        $data = $this->build->prepareFirmwareDownload($hash, 'gz');

        if($data === null) {
            $this->deviceRequests->record($hash, '', DeviceRequestFailure::RESULT_NO_FILE);
            return new Response('');
        }

        $this->orders->countDownload($hash, $data['path'], false);

        $response = new BinaryFileResponse($data['path']);
        $response->headers->set('Content-Type', $data['content_type']);
        $response->headers->set('Expires', '0');
        $response->headers->set('Cache-Control', 'must-revalidate');
        $response->headers->set('Pragma', 'public');
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $data['filename']
        );

        return $response;
    }

    // ── Prywatne metody pomocnicze ─────────────────────────────────────────

    private function handleAction(Request $request): Response
    {
        $action = $request->request->get('action', 'build');

        return match($action) {
            'changeBoard'  => new Response(self::withSuplaDevice($this->changeBoardResult($request))),
            'boardGpio'    => new Response($this->boardGpioResult($request)),
            'getFromGuid'  => new Response(
                self::withSuplaDevice(GuidBoard::verify($request->request->get('guid_definition', ''), true))
            ),
            'getFromJson'  => new Response(
                self::withSuplaDevice(JsonBoard::verify($request->request->get('json_definition', ''), true))
            ),
            default => $this->triggerBuild(),
        };
    }

    private function changeBoardResult(Request $request): string
    {
        $board = $request->request->getString('board');
        if($this->board->validBoard($board)) {
            return self::withSoc(Board::changeBoard($board, true), $board);
        }
        if($this->jsonBoard->validBoard($board)) {
            $buildBoard = $this->jsonBoard->getBoardForBuild($board);

            return self::withSoc(JsonBoard::changeBoard($board, true), is_string($buildBoard) ? $buildBoard : '');
        }

        return '';
    }

    /**
     * Mapowanie GPIO gotowego szablonu z listy płytek — to samo okno, co po wpisaniu definicji JSON.
     */
    private function boardGpioResult(Request $request): string
    {
        $definition = $this->jsonBoard->getDefinition($request->request->getString('board'));
        if($definition === null) {
            return '';
        }
        $result = JsonBoard::verify($definition);
        if(!is_array($result)) {
            return '';
        }

        return (string) json_encode([
            'message' => $result['success'] ?? $result['error'] ?? '',
            'details' => $result['details'] ?? '',
        ]);
    }

    /**
     * Dopisuje do odpowiedzi zmiany płytki jej układ — formularz blokuje opcje niedostępne na tym układzie.
     */
    private static function withSoc(mixed $json, string $board): string
    {
        if(!is_string($json)) {
            return '';
        }
        $data = json_decode($json, true);
        if(!is_array($data)) {
            return $json;
        }
        $data['soc'] = BoardCatalog::current()->soc($board);

        return (string) json_encode($data);
    }

    /**
     * Dopisuje do odpowiedzi z układem płytki (lista, GUID, JSON) wersję SuplaDevice dla nagłówka strony — ESP8266
     * i ESP32 mogą mieć osobne biblioteki.
     */
    private static function withSuplaDevice(mixed $json): string
    {
        if(!is_string($json)) {
            return '';
        }
        $data = json_decode($json, true);
        if(!is_array($data) || !is_string($data['soc'] ?? null) || !defined('GUI_SOURCE_DIR')) {
            return $json;
        }
        $data['suplaDeviceVersion'] = SuplaDeviceVersion::fromSourceDir(GUI_SOURCE_DIR, $data['soc'] ?: null);

        return (string) json_encode($data);
    }

    /**
     * Reguły pola „partitions” z builder.yaml dla formularza: identyfikatory pozycji listy pamięci, z którymi opcja
     * jest dostępna, i powód blokady z nazwami tych pozycji.
     *
     * @return array{rules: array<string, list<string>>, reasons: array<string, string>}
     */
    private function partitionRulesForJs(Options $options): array
    {
        $declarations = $options->getPartitionDeclarations();
        $rules = [];
        $reasons = [];
        foreach($options->getPartitionRules()->rules() as $option => $files) {
            $rules[$option] = array_map(static fn(string $file): string => PartitionDeclarations::PREFIX . $file, $files);
            $labels = array_map(static fn(string $file): string => $declarations->label($file, Languages::getCurrentLanguage()), $files);
            $reasons[$option] = F('form.option_flash_only', ['sizes' => implode(', ', $labels)]);
        }

        return ['rules' => $rules, 'reasons' => $reasons];
    }

    /**
     * Reguły pola „soc” z builder.json dla formularza: które opcje na których układach, powody blokady
     * (wzorce z %s = nazwa układu), nazwy układów i układ płytki wybranej na starcie.
     *
     * @return array{rules: array<string, mixed>, reasons: array<string, string>, labels: array<string, string>, current: string}
     */
    private function socRulesForJs(Options $options): array
    {
        $rules = $options->getSocRules()->rules();
        $reasons = [];
        foreach($rules as $option => $rule) {
            $reasons[$option] = SocRules::reasonTemplate($option);
        }

        return [
            'rules'   => $rules,
            'reasons' => $reasons,
            'labels'  => Soc::LABELS,
            'current' => BoardCatalog::current()->soc(BoardCatalog::current()->defaultBoard()),
        ];
    }

    private function triggerBuild(): Response
    {
        ob_start();
        $this->build->build();

        return new Response(
            (string) ob_get_clean(),
            Response::HTTP_OK,
            ['Content-Type' => 'application/json']
        );
    }

    private function hasInvalidBoard(Request $request): bool
    {
        if(!$request->request->has('board')) {
            return false;
        }
        $board = $request->request->get('board', '');

        return !$this->board->validBoard($board)
            && !$this->jsonBoard->validBoard($board)
            && $board !== 'GUID_DEFINED'
            && $board !== 'JSON_DEFINED';
    }

    private function hasInvalidFlashSize(Request $request): bool
    {
        if(!$request->request->has('flash-size')) {
            return false;
        }
        $flashSize = $request->request->get('flash-size', '');
        $board     = $request->request->get('board', '');

        // Rozmiar pamięci musi należeć do wybranej płytki (ESP8266: eesz, ESP32: PartitionScheme) — inaczej
        // powstaje błędne FQBN i kompilacja kończy się błędem „invalid option”
        if(is_string($board) && $this->board->validBoard($board)) {
            return !is_string($flashSize) || !$this->flashSizes->validForBoard($flashSize, $board);
        }
        // Szablon i własna definicja JSON — płytka z układu szablonu (np. Sonoff Dual R2 to ESP8285 bez 4 MB)
        $fqbn = is_string($board) ? $this->templateBoard($request, $board) : null;
        if($fqbn !== null) {
            return !is_string($flashSize) || !$this->flashSizes->validForBoard($flashSize, $fqbn);
        }

        return !$this->flashSizes->validFlashSize($flashSize)
            && !$this->jsonBoard->validFlashSize($flashSize, $board);
    }

    /**
     * Płytka (FQBN), na którą kompilowany jest szablon albo własna definicja JSON — tak jak w Build; null, gdy nie
     * da się jej ustalić (GUID, błędna definicja).
     */
    private function templateBoard(Request $request, string $board): ?string
    {
        if($this->jsonBoard->validBoard($board)) {
            $fqbn = $this->jsonBoard->getBoardForBuild($board);
        }
        elseif($board === 'JSON_DEFINED') {
            $definition = json_decode((string) $request->request->get('json_definition', ''));
            if(!is_object($definition) || !isset($definition->GPIO) || !is_array($definition->GPIO)) {
                return null;
            }
            $definition = JsonBoard::translateFromOld2New($definition);
            $fqbn = $this->jsonBoard->translateBoard($this->jsonBoard->getCpuByDefinition($definition));
        }
        else {
            return null;
        }

        return is_string($fqbn) && str_contains($fqbn, ':') ? $fqbn : null;
    }

    private function hasInvalidGuiParameters(Request $request): bool
    {
        foreach(['gui-version', 'builder-version', 'board-version'] as $param) {
            if($request->request->has($param)) {
                return true;
            }
        }

        return false;
    }

    private function validateCheckboxOptions(Request $request): ?string
    {
        $options   = ($this->options)();
        $available = $options->getAvailableOptions();
        $invalid   = [];

        foreach((array) $request->request->all('checkbox') as $option) {
            if(!in_array($option, $available, true)) {
                $invalid[] = $option;
            }
        }

        return empty($invalid) ? null : implode(', ', $invalid);
    }
}
