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
use App\Firmware\PartitionTable;
use App\Firmware\Soc;

use App\Sources\SourceMode;
use App\State\StateStore;
use Config\Languages;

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

use const DATA_DIR;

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

    /** Układy z radiem 802.15.4 — tylko dla nich panel pokazuje schematy partycji Zigbee (rdzeń ma je też dla C3/S2/S3 z radiem zewnętrznym) */
    private const ZIGBEE_SOCS = ['esp32c5', 'esp32c6', 'esp32h2'];

    private static ?self $current = null;

    /** @var array<string, array{name: string, id: string, details: array<mixed>}> FQBN => płytka katalogu */
    private array $boards = [];

    /**
     * @param array<mixed>          $catalog  nazwa => ['id' => FQBN, 'details' => …] (app_state arduino.boards)
     * @param array<string, string> $declared układ => FQBN (deklaracje trybu)
     * @param array<mixed>          $config   ustawienia z panelu
     * @param string                $partitionsDir katalog partitions/ źródeł trybu (tabele z sekcji PARTITIONS)
     */
    public function __construct(
        array $catalog,
        private readonly array $declared,
        private readonly array $config = [],
        private readonly ?PartitionDeclarations $partitions = null,
        private readonly string $partitionsDir = '',
    ) {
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
            Options::get()->getPartitionDeclarations(),
            DATA_DIR . '/github/' . SourceMode::current()->directory() . '/partitions',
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
            break;
        }

        return $result + $this->firmwarePartitions($fqbn);
    }

    /**
     * Tabele partycji firmware (sekcja PARTITIONS) dostępne na układzie płytki — bez ustawień panelu, o tabelach
     * decyduje firmware; pomijane, gdy pliku nie ma w źródłach trybu albo tabela jest identyczna ze schematem rdzenia
     * (wtedy obowiązuje schemat rdzenia i hash zamówienia się nie zmienia).
     *
     * @return array<string, string> nazwa => identyfikator („Partitions=<plik>”)
     */
    private function firmwarePartitions(string $fqbn): array
    {
        $result = [];
        // Bez tabel rdzenia w katalogu (sprzed app:arduino:boards) nie da się wykluczyć duplikatu schematu rdzenia
        if ($this->partitions === null || !is_array($this->details($fqbn)['partitions'] ?? null)) {
            return $result;
        }
        foreach ($this->partitions->forSoc($this->soc($fqbn)) as $file) {
            $table = PartitionTable::fromFile("{$this->partitionsDir}/{$file}.csv");
            if ($table !== null && !$this->isCoreScheme($fqbn, $table)) {
                $result[$this->partitions->label($file, Languages::getCurrentLanguage())] = PartitionDeclarations::PREFIX . $file;
            }
        }

        return $result;
    }

    /**
     * Tabela identyczna z którymś schematem rdzenia płytki (katalog płytek, details.partitions).
     */
    private function isCoreScheme(string $fqbn, PartitionTable $table): bool
    {
        $tables = $this->details($fqbn)['partitions'] ?? null;
        foreach (is_array($tables) ? $tables : [] as $data) {
            $core = PartitionTable::fromArray($data);
            if ($core !== null && $core->sameAs($table)) {
                return true;
            }
        }

        return false;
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
     * Wszystkie rozmiary pamięci płytki z rdzenia (dla panelu); schematy Zigbee tylko dla układów z radiem 802.15.4.
     *
     * @return array<string, string> nazwa => identyfikator
     */
    public function allFlashSizes(string $fqbn): array
    {
        $result = [];
        $zigbee = in_array($this->soc($fqbn), self::ZIGBEE_SOCS, true);
        $options = $this->details($fqbn)['config_options'] ?? [];
        foreach (is_array($options) ? $options : [] as $option) {
            if (!is_array($option) || !in_array($option['option'] ?? null, ['eesz', 'PartitionScheme'], true)) {
                continue;
            }
            foreach (is_array($option['values'] ?? null) ? $option['values'] : [] as $value) {
                if (is_array($value) && is_string($value['value'] ?? null) && ($zigbee || !str_contains($value['value'], 'zigbee'))) {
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
     * Czy płytka ma w rdzeniu opcję menu z daną wartością (np. ZigbeeMode=zczr).
     */
    public function hasOption(string $fqbn, string $option, string $value): bool
    {
        $options = $this->details($fqbn)['config_options'] ?? [];
        foreach (is_array($options) ? $options : [] as $item) {
            if (!is_array($item) || ($item['option'] ?? null) !== $option) {
                continue;
            }
            foreach (is_array($item['values'] ?? null) ? $item['values'] : [] as $entry) {
                if (is_array($entry) && ($entry['value'] ?? null) === $value) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Pozycje listy pamięci płytki bez partycji OTA — formularz blokuje przy nich aktualizację przez sieć.
     *
     * @return list<string> identyfikatory pamięci
     */
    public function flashSizesWithoutOta(string $fqbn): array
    {
        $base = self::baseFqbn($fqbn);
        $result = [];
        foreach ($this->flashSizes($base) as $id) {
            if ($this->partition("{$base}:{$id}")?->ota === false) {
                $result[] = $id;
            }
        }

        return $result;
    }

    /**
     * Tabela partycji pamięci z FQBN: schemat rdzenia (PartitionScheme=…, z katalogu płytek) albo tabela firmware
     * (Partitions=…, z katalogu partitions/ źródeł trybu); null — brak danych (ESP8266, katalog sprzed zapisu tabel).
     */
    public function partition(string $fqbn): ?PartitionTable
    {
        $file = PartitionDeclarations::fileFromFlashSize($fqbn);
        if ($file !== null) {
            return PartitionTable::fromFile("{$this->partitionsDir}/{$file}.csv");
        }
        if (preg_match('/[:,]PartitionScheme=([^,]+)/', $fqbn, $match) !== 1) {
            return null;
        }
        $tables = $this->details($fqbn)['partitions'] ?? null;

        return is_array($tables) ? PartitionTable::fromArray($tables[$match[1]] ?? null) : null;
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
