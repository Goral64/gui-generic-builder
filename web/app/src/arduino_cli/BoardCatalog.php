<?php

/**
 * GUI-Generic Builder
 * BoardCatalog.php — płytki buildera w jednym miejscu: katalog z rdzeni arduino-cli (app:arduino:boards),
 * układy zadeklarowane przez firmware trybu (sekcja BOARDS w builder.json) i ustawienia z panelu (builder.boards)
 *
 * Ustawienia z panelu są osobne dla każdego trybu: {modes: {main: {boards, default}, test: …, fork: …, fork-test: …}}.
 * Dawny wspólny zapis ({boards, default}) obowiązuje każdy tryb, dopóki panel nie zapisze ustawień per tryb.
 *
 * Bez ustawień z panelu formularz wygląda jak przed wprowadzeniem katalogu: te same nazwy, kolejność, oznaczenie
 * beta ESP32-C6, rozmiary pamięci i płytka domyślna ESP8266 1 MB.
 *
 * @author Goral64
 */

namespace arduino_cli;

use App\Firmware\Options;
use App\Firmware\Soc;

use App\Sources\SourceMode;
use App\State\StateStore;

use function array_flip;
use function array_slice;
use function array_search;
use function explode;
use function hexdec;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function preg_match;
use function reset;
use function sort;
use function str_contains;
use function uasort;

final class BoardCatalog
{
    /** Ustawienia płytek z panelu (app_state), osobne dla każdego trybu */
    public const CONFIG = 'builder.boards';

    /** Rozmiary pamięci dostępne domyślnie (dawne FlashSizes::$validFlashSizes) */
    public const DEFAULT_FLASH = ['eesz=1M64', 'eesz=2M64', 'eesz=4M1M', 'PartitionScheme=min_spiffs'];

    public const DEFAULT_BOARD = 'esp8266:esp8266:generic';

    public const DEFAULT_BOARD_FLASH = 'eesz=1M64';

    public const BETA_SUFFIX = ' (⚠️beta)';

    /** Nazwy i oznaczenia sprzed ustawień płytek (dawniej na sztywno w Board) */
    private const LEGACY_LABELS = ['esp32:esp32:d32' => 'ESP32 Dev Module'];

    /** Płytki oznaczane jako beta, dopóki panel nie zapisze dla nich innego ustawienia (C5, C6) */
    private const LEGACY_BETA = ['esp32:esp32:esp32c6', 'esp32:esp32:esp32c5'];

    /** Adres bootloadera, gdy katalog go nie zawiera (dawniej na sztywno w Build) */
    private const LEGACY_BOOTLOADER = ['esp32' => '0x1000', 'esp32s2' => '0x1000'];

    private static ?self $current = null;

    /** @var array<string, array{name: string, id: string, details: array<mixed>}> FQBN => płytka katalogu */
    private array $boards = [];

    /**
     * @param array<mixed>          $catalog  nazwa => ['id' => FQBN, 'details' => …] (app_state arduino.boards)
     * @param array<string, string> $declared układ => FQBN (deklaracje trybu)
     * @param array<mixed>          $config   ustawienia z panelu
     */
    public function __construct(array $catalog, private readonly array $declared, private readonly array $config = [])
    {
        foreach ($catalog as $name => $board) {
            if (is_array($board) && is_string($board['id'] ?? null)) {
                $details = is_array($board['details'] ?? null) ? $board['details'] : [];
                $this->boards[$board['id']] = ['name' => (string) $name, 'id' => $board['id'], 'details' => $details];
            }
        }
    }

    /**
     * Katalog bieżącego żądania (tryb: deklaracje z builder.json jego źródeł).
     */
    public static function current(): self
    {
        return self::$current ??= new self(
            StateStore::shared()->get(StateStore::ARDUINO_BOARDS) ?? [],
            Options::get()->getBoardDeclarations()->boards,
            self::modeConfig(StateStore::shared()->get(self::CONFIG) ?? [], SourceMode::current()),
        );
    }

    /**
     * Ustawienia płytek trybu z zapisu w app_state; dawny wspólny zapis obowiązuje każdy tryb.
     *
     * @param array<mixed> $state zawartość builder.boards
     * @return array<mixed>
     */
    public static function modeConfig(array $state, SourceMode $mode): array
    {
        if (is_array($state['modes'] ?? null)) {
            $config = $state['modes'][$mode->value] ?? [];

            return is_array($config) ? $config : [];
        }

        return isset($state['boards']) || isset($state['default']) ? $state : [];
    }

    /**
     * Zapis builder.boards z nowymi ustawieniami jednego trybu. Dawny wspólny zapis zostaje rozpisany na wszystkie
     * tryby, żeby zmiana jednego nie ruszyła formularza pozostałych.
     *
     * @param array<mixed> $state  dotychczasowa zawartość builder.boards
     * @param array<mixed> $config ustawienia trybu ({boards, default})
     * @return array{modes: array<string, array<mixed>>}
     */
    public static function withModeConfig(array $state, SourceMode $mode, array $config): array
    {
        $modes = [];
        foreach (SourceMode::cases() as $case) {
            $modes[$case->value] = self::modeConfig($state, $case);
        }
        $modes[$mode->value] = $config;

        return ['modes' => $modes];
    }

    /**
     * Podstawienie katalogu (testy, komendy bez pełnego środowiska starego kodu).
     */
    public static function setCurrent(?self $catalog): void
    {
        self::$current = $catalog;
    }

    /**
     * Płytki formularza: zadeklarowane przez firmware, obecne w rdzeniach i włączone; po kolejności z ustawień.
     *
     * @return array<string, array{id: string, details: array<mixed>}> nazwa w formularzu => płytka
     */
    public function formBoards(): array
    {
        $boards = [];
        foreach ($this->declared as $fqbn) {
            $settings = $this->settings($fqbn);
            if (isset($this->boards[$fqbn]) && $settings['enabled']) {
                $boards[$fqbn] = $settings;
            }
        }
        uasort($boards, static fn(array $a, array $b): int => [$a['order'], $a['label']] <=> [$b['order'], $b['label']]);
        $result = [];
        foreach ($boards as $fqbn => $settings) {
            $label = $settings['label'] . ($settings['beta'] ? self::BETA_SUFFIX : '');
            $result[$label] = ['id' => $fqbn, 'details' => $this->boards[$fqbn]['details']];
        }

        return $result;
    }

    public function isFormBoard(string $fqbn): bool
    {
        foreach ($this->formBoards() as $board) {
            if ($board['id'] === $fqbn) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ustawienia płytki z panelu uzupełnione wartościami domyślnymi.
     *
     * @return array{enabled: bool, label: string, order: int, beta: bool, flash: list<string>}
     */
    public function settings(string $fqbn): array
    {
        $boards = is_array($this->config['boards'] ?? null) ? $this->config['boards'] : [];
        $saved = is_array($boards[$fqbn] ?? null) ? $boards[$fqbn] : [];
        $catalogName = $this->boards[$fqbn]['name'] ?? $fqbn;
        $flash = [];
        foreach (is_array($saved['flash'] ?? null) ? $saved['flash'] : self::DEFAULT_FLASH as $size) {
            if (is_string($size)) {
                $flash[] = $size;
            }
        }

        return [
            'enabled' => is_bool($saved['enabled'] ?? null) ? $saved['enabled'] : true,
            'label' => is_string($saved['label'] ?? null) && $saved['label'] !== '' ? $saved['label'] : (self::LEGACY_LABELS[$fqbn] ?? $catalogName),
            // Kolejność domyślna jak dawniej: alfabetycznie po nazwie z rdzenia
            'order' => is_int($saved['order'] ?? null) ? $saved['order'] : $this->catalogPosition($fqbn),
            'beta' => is_bool($saved['beta'] ?? null) ? $saved['beta'] : in_array($fqbn, self::LEGACY_BETA, true),
            'flash' => $flash,
        ];
    }

    /**
     * Zapisane ustawienia płytki w dotychczasowej postaci albo null (płytka bez zapisu).
     *
     * @return array<mixed>|null
     */
    public function savedSettings(string $fqbn): ?array
    {
        $boards = is_array($this->config['boards'] ?? null) ? $this->config['boards'] : [];

        return is_array($boards[$fqbn] ?? null) ? $boards[$fqbn] : null;
    }

    private function catalogPosition(string $fqbn): int
    {
        $names = [];
        foreach ($this->boards as $board) {
            $names[] = $board['name'];
        }
        sort($names);
        $position = array_search($this->boards[$fqbn]['name'] ?? '', $names, true);

        return is_int($position) ? $position * 10 : 1000;
    }

    /**
     * Czy płytka jest w katalogu (także wyłączona w formularzu) — stare zamówienia muszą się dalej kompilować.
     */
    public function isKnown(string $fqbn): bool
    {
        return isset($this->boards[self::baseFqbn($fqbn)]);
    }

    /**
     * @return array<mixed>|null szczegóły płytki z rdzenia
     */
    public function details(string $fqbn): ?array
    {
        return $this->boards[self::baseFqbn($fqbn)]['details'] ?? null;
    }

    /**
     * Układ płytki (identyfikator jak w polu „soc”): z deklaracji firmware, z dotychczasowej listy albo z FQBN;
     * przyjmuje też etykietę CPU („ESP32-C3”).
     */
    public function soc(string $boardOrCpu): string
    {
        if (!str_contains($boardOrCpu, ':')) {
            return Soc::of($boardOrCpu);
        }
        $fqbn = self::baseFqbn($boardOrCpu);
        $soc = array_flip($this->declared)[$fqbn] ?? array_flip(BoardDeclarations::LEGACY)[$fqbn] ?? null;

        return is_string($soc) ? $soc : Soc::of($fqbn);
    }

    /**
     * Płytka dla układu (np. z szablonu JSON albo etykiety CPU): zadeklarowana w trybie, zapasowo dotychczasowa.
     */
    public function fqbnForSoc(string $soc): ?string
    {
        return $this->declared[$soc] ?? BoardDeclarations::LEGACY[$soc] ?? null;
    }

    /**
     * Rozmiary pamięci płytki: z opcji rdzenia („eesz” / „PartitionScheme”) zawężone ustawieniami.
     *
     * @return array<string, string> nazwa => identyfikator (np. „eesz=1M64”)
     */
    public function flashSizes(string $fqbn): array
    {
        $fqbn = self::baseFqbn($fqbn);
        $allowed = $this->settings($fqbn)['flash'];
        $result = [];
        $options = $this->details($fqbn)['config_options'] ?? [];
        foreach (is_array($options) ? $options : [] as $option) {
            if (!is_array($option) || !in_array($option['option'] ?? null, ['eesz', 'PartitionScheme'], true)) {
                continue;
            }
            foreach (is_array($option['values'] ?? null) ? $option['values'] : [] as $value) {
                if (!is_array($value) || !is_string($value['value'] ?? null)) {
                    continue;
                }
                $id = $option['option'] . '=' . $value['value'];
                $label = $value['value_label'] ?? null;
                if (in_array($id, $allowed, true)) {
                    $result[is_string($label) ? $label : $id] = $id;
                }
            }

            return $result;
        }

        return $result;
    }

    /**
     * Czy rdzeń ma dla płytki taki rozmiar pamięci („eesz=…” / „PartitionScheme=…”), bez zawężania ustawieniami panelu.
     * Null, gdy nie da się tego ustalić: płytki nie ma w katalogu, rdzeń nie podaje tej opcji albo rozmiar to tabela
     * partycji firmware („Partitions=…”).
     */
    public function coreHasFlashSize(string $fqbn, string $flashSize): ?bool
    {
        [$name] = explode('=', $flashSize, 2);
        if (!in_array($name, ['eesz', 'PartitionScheme'], true)) {
            return null;
        }
        $options = $this->details($fqbn)['config_options'] ?? [];
        foreach (is_array($options) ? $options : [] as $option) {
            if (!is_array($option) || ($option['option'] ?? null) !== $name) {
                continue;
            }
            foreach (is_array($option['values'] ?? null) ? $option['values'] : [] as $value) {
                if (is_array($value) && is_string($value['value'] ?? null) && $name . '=' . $value['value'] === $flashSize) {
                    return true;
                }
            }

            return false;
        }

        return null;
    }

    /**
     * Wszystkie rozmiary pamięci płytki z rdzenia (dla panelu).
     *
     * @return array<string, string> nazwa => identyfikator
     */
    public function allFlashSizes(string $fqbn): array
    {
        $result = [];
        $options = $this->details($fqbn)['config_options'] ?? [];
        foreach (is_array($options) ? $options : [] as $option) {
            if (!is_array($option) || !in_array($option['option'] ?? null, ['eesz', 'PartitionScheme'], true)) {
                continue;
            }
            foreach (is_array($option['values'] ?? null) ? $option['values'] : [] as $value) {
                if (is_array($value) && is_string($value['value'] ?? null)) {
                    $id = $option['option'] . '=' . $value['value'];
                    $label = $value['value_label'] ?? null;
                    $result[is_string($label) ? $label : $id] = $id;
                }
            }
        }

        return $result;
    }

    /**
     * Płytka zaznaczona po otwarciu formularza (ustawienia; zapasowo ESP8266, potem pierwsza z listy).
     */
    public function defaultBoard(): string
    {
        $default = is_array($this->config['default'] ?? null) ? $this->config['default'] : [];
        foreach ([$default['fqbn'] ?? null, self::DEFAULT_BOARD] as $candidate) {
            if (is_string($candidate) && $this->isFormBoard($candidate)) {
                return $candidate;
            }
        }
        $first = $this->formBoards();

        return $first === [] ? self::DEFAULT_BOARD : (string) reset($first)['id'];
    }

    public function defaultFlashSize(): string
    {
        $default = is_array($this->config['default'] ?? null) ? $this->config['default'] : [];
        $sizes = $this->flashSizes($this->defaultBoard());
        foreach ([$default['flash'] ?? null, self::DEFAULT_BOARD_FLASH] as $candidate) {
            if (is_string($candidate) && in_array($candidate, $sizes, true)) {
                return $candidate;
            }
        }

        return $sizes === [] ? self::DEFAULT_BOARD_FLASH : (string) reset($sizes);
    }

    /**
     * Układ procesora z rdzenia (build.mcu, np. esp32c3) — nazwa dla esptool.
     */
    public function mcu(string $fqbn): string
    {
        $mcu = $this->details($fqbn)['mcu'] ?? null;

        return is_string($mcu) && $mcu !== '' ? $mcu : $this->soc($fqbn);
    }

    /**
     * Adres bootloadera przy sklejaniu merged.bin i w manifeście ESP Web Tools (z build.bootloader_addr).
     */
    public function bootloaderOffset(string $fqbn): string
    {
        $address = $this->details($fqbn)['bootloader_addr'] ?? null;
        if (is_string($address) && preg_match('/^0x[0-9a-f]+$/i', $address) === 1) {
            return $address;
        }

        return self::LEGACY_BOOTLOADER[$this->mcu($fqbn)] ?? '0x0';
    }

    public function bootloaderOffsetInt(string $fqbn): int
    {
        return (int) hexdec($this->bootloaderOffset($fqbn));
    }

    /**
     * Układy RISC-V (ESP32-C…, -H…, -P…) — kompilacja z flagą CONFIG_IDF_TARGET_<UKŁAD> (dawniej C3 i C6).
     */
    public static function isRiscV(string $soc): bool
    {
        return preg_match('/^esp32[chp]\d/', $soc) === 1;
    }

    /**
     * Taktowanie 160 MHz — tylko układy ESP8266/ESP8285.
     */
    public function hasCpuFrequency(string $boardOrCpu): bool
    {
        return in_array($this->soc($boardOrCpu), ['esp8266', 'esp8285'], true);
    }

    /**
     * FQBN płytki bez opcji (esp32:esp32:esp32c3:PartitionScheme=… → esp32:esp32:esp32c3).
     */
    public static function baseFqbn(string $fqbn): string
    {
        $parts = explode(':', $fqbn);

        return implode(':', array_slice($parts, 0, 3));
    }
}
