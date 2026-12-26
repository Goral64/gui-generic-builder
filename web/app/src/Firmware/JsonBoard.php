<?php

namespace App\Firmware;

use arduino_cli\Board;
use arduino_cli\BoardCatalog;
use arduino_cli\BoardTrait;
use arduino_cli\Condition;
use arduino_cli\JsonBoardDefines;
use App\View\Fragments;

use function arduino_cli\T;
use function array_keys;
use function array_merge;
use function ceil;
use function max;
use function array_unique;
use function count;
use function in_array;
use function is_array;
use function is_scalar;
use function json_decode;
use function json_encode;
use function mb_strlen;
use function is_object;
use function is_string;
use function preg_replace;
use function sprintf;
use function strtoupper;
use function strtolower;

/**
 * @author Goral64
 */
class JsonBoard
{
    use BoardTrait;

    public const FORMAT_OLD = "OLD";
    public const FORMAT_NEW = "NEW";
    public const FORMAT_OLD_GG = "OLD (GUI Generic)";
    public const FORMAT_NEW_GG = "NEW (GUI Generic)";
    public const BTNACTION = ["ON", "OFF", "TOGGLE"];
    /** Najwięcej wierszy w kolumnie tabeli GPIO (tyle, ile pozycji ma szablon ESP8266) */
    public const GPIO_ROWS = 14;
    /** Układ → możliwe liczby pozycji GPIO w szablonie (36 mają ESP32 i ESP32-S2) */
    public const CPU_LENGTHS = [
        CPU::ESP8266 => [13, 14],
        CPU::ESP8285 => [13, 14],
        CPU::ESP32 => [36],
        CPU::ESP32S2 => [36],
        CPU::ESP32C3 => [22],
        CPU::ESP32C5 => [29],
        CPU::ESP32C6 => [31],
        CPU::ESP32S3 => [38],
    ];
    /** Najdłuższa nazwa płytki w definicji JSON — kolumna firmware_builds.board_name */
    public const NAME_MAX = 150;
    protected $format = null;
    protected $cpu = null;
    protected string $errors = "";
    protected string $success = "";
    /** @var list<array<string, mixed>> pozycje szablonu fragment/details */
    protected array $details = [];
    protected object $definition;
    protected array $options = [];
    private array $validBoards = [];
    protected array $expanderFunction = [1 => 'json_board.relay', 2 => 'json_board.button'];
    protected $flashSize = null;
    private $registered = [];
    private $available = [];
    private $new = [];
    private static $instances = [];
    private array $validFlashSizes = [];

    public function __construct()
    {
        $this->setRegistered();
        $this->setNew();
        $this->setAvailable();
    }

    protected function __clone() {}

    public static function get(): JsonBoard
    {
        $cls = static::class;
        if (!isset(self::$instances[$cls])) {
            self::$instances[$cls] = new self();
        }

        return self::$instances[$cls];
    }

    public static function verify($definition, bool $json = false)
    {
        $result = (new self())->verifyJson($definition);
        return $json ? json_encode($result) : $result;
    }

    protected function verifyJson($json): array
    {
        $result = [];
        // Niepoprawny JSON albo wartość prosta (liczba, tekst) — komunikat zamiast błędu przypisania do właściwości
        $definition = is_string($json) ? json_decode($json) : null;
        if (is_object($definition)) {
            $this->definition = $definition;
            if ($this->checkBoard()) {
                $this->success = T('json_board.title');
            } else {
                $this->errors = T('json_board.invalid');
            }
        } else {
            $this->errors = T('json_board.invalid_json');
        }
        if (!empty($this->success)) {
            $result = [
                "success" => Fragments::message(Fragments::OK, $this->success),
                "details" => Fragments::details($this->details),
                "options" => $this->options,
                "cpu" => json_decode(Board::getBoardCpu($this->cpu, true)),
                "cpuFreq" => json_decode(Board::getCpuFrequency($this->cpu, true)),
                "flashSize" => json_decode(FlashSizes::getFlashSizes($this->cpu, true)),
                "flashSizeSelected" => $this->flashSize ?? "",
                // Układ z definicji — formularz blokuje opcje na nim niedostępne
                "soc" => BoardCatalog::current()->soc(is_string($this->cpu) ? $this->cpu : ""),
            ];
        } elseif (!empty($this->errors)) {
            $result = [
                "error" => Fragments::message(Fragments::ERROR, $this->errors),
                "details" => Fragments::details($this->details),
            ];
        }
        return $result;
    }

    /** Czy nazwa płytki w definicji JSON nie zmieści się w zamówieniu */
    public static function nameTooLong(string $json): bool
    {
        $definition = json_decode($json);
        $name = is_object($definition) ? ($definition->NAME ?? '') : '';

        return is_scalar($name) && mb_strlen((string) $name) > self::NAME_MAX;
    }

    protected function checkBoard(): bool
    {
        $result = true;
        $format = '';
        if (!isset($this->definition->NAME) || !isset($this->definition->GPIO)) {
            $this->details[] = self::text(T('json_board.missing_params'));
            return false;
        }
        if (self::nameTooLong((string) json_encode($this->definition))) {
            $this->details[] = self::text(T('json_board.name_too_long', ['max' => self::NAME_MAX]));
            return false;
        }
        $addedFlag = false;
        if (count(
            $this->definition->GPIO,
        ) == 13 && !isset($this->definition->FLAG) && !isset($this->definition->BTNADC)) {
            $this->definition->FLAG = 0;
            $addedFlag = true;
        }
        $this->format = $this->getFormatByGpio($this->definition->GPIO);
        if (is_null($this->format)) {
            $this->details[] = self::text(T('json_board.invalid_gpio'));
            return false;
        }
        if (isset($this->definition->BTNADC) || isset($this->definition->COND) || !isset($this->definition->FLAG) || !isset($this->definition->BASE) || $addedFlag) {
            $format = ($this->format == self::FORMAT_NEW ? self::FORMAT_NEW_GG : self::FORMAT_OLD_GG);
        }
        // Pole CPU (rozszerzenie buildera) wskazuje układ, którego nie da się poznać po długości szablonu (36: ESP32 albo S2)
        $gpioCount = is_array($this->definition->GPIO) ? count($this->definition->GPIO) : 0;
        if (isset($this->definition->CPU)) {
            $cpuField = self::cpuFromField($this->definition->CPU);
            if ($cpuField === null) {
                $this->details[] = self::text(T('json_board.unknown_cpu', ['cpu' => is_string($this->definition->CPU) ? $this->definition->CPU : (string) json_encode($this->definition->CPU)]));
                return false;
            }
            if (!in_array($gpioCount, self::CPU_LENGTHS[$cpuField], true)) {
                $this->details[] = self::text(T('json_board.cpu_mismatch', ['cpu' => $cpuField, 'count' => $gpioCount]));
                return false;
            }
        }
        $this->cpu = $this->getCpuByDefinition($this->definition);
        $name = $this->definition->NAME;
        $this->details[] = self::field(T('json_board.name'), is_scalar($name) ? (string) $name : (string) json_encode($name));
        $this->details[] = self::text(T('json_board.format') . ": " . T($format) . "\n");
        $this->details[] = self::field("CPU", self::scalar($this->cpu));
        if ($gpioCount == 36 && !isset($this->definition->CPU)) {
            $this->details[] = self::text(T('json_board.esp32_assumed') . "\n");
        }
        if (isset($this->definition->FLASH) && $this->definition->FLASH) {
            if ((new FlashSizes())->validFlashSize("eesz=" . $this->definition->FLASH)) {
                $this->flashSize = "eesz=" . $this->definition->FLASH;
            } elseif ((new FlashSizes())->validFlashSize("PartitionScheme=" . $this->definition->FLASH)) {
                $this->flashSize = "PartitionScheme=" . $this->definition->FLASH;
            }
            if ($this->flashSize) {
                $this->details[] = self::field("Flash Size", self::scalar(FlashSizes::getSizeName($this->flashSize)));
            }
        }

        // Komórki tabeli GPIO (pin, funkcja) — wypisywane w kolumnach po maksymalnie GPIO_ROWS wierszy
        $gpioCells = [];
        GPIO::init();
        foreach ($this->definition->GPIO as $i => $gpio) {
            $note = null;
            if ($i == 13 && !in_array($this->cpu, [CPU::ESP32, CPU::ESP32C3, CPU::ESP32C5, CPU::ESP32C6, CPU::ESP32S2, CPU::ESP32S3])) {
                $function = GPIO::A0[$this->format][$gpio] ?? $gpio;
                if ($gpio > 0 && $gpio != 15) {
                    if ($gpio == GPIO::ADC_PIN) {
                        $this->options = array_merge($this->options, GPIO::OPTION["ADC Pin"]);
                    } elseif ($gpio == 2 || $gpio == 4736) {
                        $this->options = array_merge($this->options, ["SUPLA_NTC_10K"]);
                    } else {
                        $this->options = array_merge($this->options, ["SUPLA_ANALOG_READING_MAP"]);
                    }
                }
            } elseif ($this->cpu == CPU::ESP8266 && ($i == 6 || $i == 7)) {
                continue;
            } else {
                $rules = Options::get()->getGpioRules();
                $function = GPIO::label($this->format, $gpio, $this->cpu, $rules);
                // Firmware zna kod: enum (stary format — FunctionOld) albo zakres kodów z builder.yaml
                $known = $this->format === self::FORMAT_OLD
                    ? GPIO::isRegistered($this->format, $gpio, $this->cpu)
                    : GPIO::enumName($this->format, $gpio, $this->cpu, $rules) !== null;
                if ($known) {
                    $options = GPIO::options($this->format, $gpio, $this->cpu, $rules);
                    if ($options !== null) {
                        $this->options = array_merge($this->options, $options);
                    } else {
                        $result = false;
                        $note = T('json_board.unsupported') . "!";
                    }
                } else {
                    $result = false;
                    $note = T('json_board.unsupported') . "!!!";
                }
            }
            $gpioCells[] = [GPIO::NAME[$this->cpu][$i], $function, $note];
        }
        if (count($this->definition->GPIO) == 13) {
            if (isset($this->definition->FLAG)) {
                $gpioCells[] = [GPIO::NAME[$this->cpu][13], GPIO::A0[$this->format][$this->definition->FLAG] ?? $this->definition->FLAG, null];
                if ($this->definition->FLAG > 0 && $this->definition->FLAG != 15) {
                    if ($this->definition->FLAG == 2) {
                        $this->options = array_merge($this->options, ["SUPLA_NTC_10K"]);
                    } else {
                        $this->options = array_merge($this->options, ["SUPLA_ANALOG_READING_MAP"]);
                    }
                }
            } elseif (isset($this->definition->BTNADC)) {
                $gpioCells[] = [GPIO::NAME[$this->cpu][13], T('json_board.analog_button'), null];
            }
        }
        $this->details[] = self::gpioTable($gpioCells);
        // Dodatkowe sekcje (przyciski analogowe, warunki, ekspandery) — osobna tabela pod GPIO
        $sections = [];
        if (isset($this->definition->BTNADC)) {
            $rows = [];
            $index = 0;
            $action = strtolower(T(self::BTNACTION[2]));
            foreach ($this->definition->BTNADC as $btnAdc) {
                $index++;
                if ($btnAdc > 0) {
                    if (isset($this->definition->BTNACTION)) {
                        $action = strtolower(T(self::BTNACTION[$this->definition->BTNACTION[$index - 1]]));
                    }
                    $rows[] = ['key' => "#Button " . $index . ":", 'value' => self::scalar($btnAdc), 'note' => $action];
                }
            }
            $sections[] = ['title' => T('json_board.analog_buttons'), 'rows' => $rows];
        }
        if (isset($this->definition->COND)) {
            $this->options = array_merge($this->options, ["SUPLA_CONDITIONS"]);
            $rows = [];
            foreach ($this->definition->COND as $condition) {
                Condition::addOptions($this->options, $condition);
                $conditionDetails = sprintf(
                    "%s %s #%s:%s%s",
                    T(Condition::getConditionDesc($condition[4])),
                    T(Condition::getTypeDesc($condition[2])),
                    $condition[3],
                    $condition[5] !== "" ? " ON: " . $condition[5] : "",
                    $condition[6] !== "" ? " OFF: " . $condition[6] : "",
                );
                $rows[] = [
                    'key' => "#" . T(Condition::getTypeExecuitiveDesc($condition[0])) . " " . ($condition[1] + 1),
                    'value' => $conditionDetails,
                    'note' => null,
                ];
            }
            $sections[] = ['title' => T('json_board.conditions'), 'rows' => $rows];
        }

        // @TODO sprawdzenie poprawności definicji ekspanderów
        foreach (['MCP23017', 'PCF8574', 'PCF8575'] as $expander) {
            if (isset($this->definition->$expander)) {
                $this->options = array_merge($this->options, ["SUPLA_" . $expander]);
                $sections[] = ['title' => T($expander), 'rows' => $this->getExpanderDetails($this->definition->$expander)];
            }
        }
        if (isset($this->definition->BUILD)) {
            foreach ($this->definition->BUILD as $buildOption) {
                if (in_array($buildOption, Options::get()->getBuild())) {
                    $this->options = array_merge($this->options, [$buildOption]);
                }
            }
        }
        if ($sections !== []) {
            $this->details[] = ['type' => 'table', 'sections' => $sections];
        }
        if ($this->format == self::FORMAT_OLD) {
            $definition = self::translateFromOld2New($this->definition);
            unset($definition->FLAG, $definition->BASE);
            $this->details[] = [
                'type' => 'code',
                'label' => T('json_board.format'),
                'suffix' => 'NEW (GUI Generic):',
                'text' => (string) json_encode($definition),
            ];
        }
        if (!$result) {
            $this->details[] = self::text("\n" . T('json_board.partial_support'));
            $this->details[] = self::text("\n" . T('json_board.may_not_work'));
        }
        $this->details[] = self::text("\n" . T('json_board.ready'));
        $options = array_unique($this->options);
        // $this->options = [["name" => "SUPLA_TEMPLATE_BOARD_JSON", "checked" => true]];
        $this->options = [];
        foreach ($options as $option) {
            $this->options[] = ["name" => $option, "checked" => true];
        }
        return true;
    }

    /**
     * Tabela GPIO szablonu: kolumny po maksymalnie GPIO_ROWS wierszy (jak ESP8266), wypełniane od góry, kolumna po kolumnie.
     *
     * @param list<array{0: string, 1: mixed, 2: ?string}> $cells pin, funkcja i uwaga (brak obsługi)
     *
     * @return array<string, mixed> pozycja szczegółów dla szablonu fragment/details
     */
    private static function gpioTable(array $cells): array
    {
        $count = count($cells);
        $columns = max(1, (int) ceil($count / self::GPIO_ROWS));
        $rows = (int) ceil($count / $columns);
        $table = [];
        for ($row = 0; $row < $rows; $row++) {
            $line = [];
            for ($column = 0; $column < $columns; $column++) {
                $cell = $cells[$column * $rows + $row] ?? null;
                $line[] = $cell === null
                    ? null
                    : ['pin' => $cell[0], 'function' => self::scalar($cell[1]), 'note' => $cell[2]];
            }
            $table[] = $line;
        }

        return ['type' => 'gpio', 'columns' => $columns, 'rows' => $table];
    }

    /**
     * @return array{type: string, text: string}
     */
    private static function text(string $text): array
    {
        return ['type' => 'text', 'text' => $text];
    }

    /**
     * @return array{type: string, label: string, value: string}
     */
    private static function field(string $label, string $value): array
    {
        return ['type' => 'field', 'label' => $label, 'value' => $value];
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return list<array{key: string, value: string, note: null}> wiersze sekcji ekspandera
     */
    protected function getExpanderDetails($expanderJSON): array
    {
        $expanderDetails = [];
        $rows = [];
        foreach ($expanderJSON as $expander) {
            foreach ($expander as $expanderData) {
                if (is_array($expanderData) || !$expanderData) {
                    continue;
                }
                $expanderDetails[$expander[0][0]][$expanderData] = $this->expanderFunction[$expander[0][1]] ?? $expander[0][1];
            }
        }
        foreach ($expanderDetails as $key => $expander) {
            $rows[] = ['key' => "I2C:", 'value' => " 0x2" . $key, 'note' => null];
            foreach ($expander as $keyData => $expanderData) {
                $rows[] = ['key' => "#$keyData:", 'value' => T($expanderData), 'note' => null];
            }
        }
        return $rows;
    }

    /**
     * @return array
     */
    public function getRegistered(): array
    {
        return $this->registered;
    }

    public function setRegistered(): void
    {
        $registered = JsonBoardDefines::$DEFINES;
        $this->registered = $registered;
    }

    /**
     * @return array
     */
    public function getAvailable(): array
    {
        return $this->available;
    }

    public function setAvailable(): void
    {
        $available = $this->registered;
        $this->available = $available;
    }

    /**
     * @return array
     */
    public function getNew(): array
    {
        return $this->new;
    }

    public function setNew(): void
    {
        $new = [];
        $this->new = $new;
    }

    public function getValidBoards(): array
    {
        return $this->validBoards;
    }

    /**
     * Definicja JSON gotowego szablonu z listy płytek; null, gdy takiego szablonu nie ma.
     */
    public function getDefinition(string $boardId): ?string
    {
        $definition = is_array($this->available) ? ($this->available[$boardId] ?? null) : null;

        return is_string($definition) ? $definition : null;
    }

    public function validBoard($boardId): bool
    {
        return array_key_exists($boardId, $this->available);
    }

    public function getValidBoardCpu($boardId)
    {
        return Board::getBoardCpu($this->getBoard($boardId));
    }

    public function getValidCpuFrequency($boardId)
    {
        $result = [];
        if ($boardId == "JSON_DEFINED") {
            return $result;
        }
        return json_decode(Board::getCpuFrequency($this->getBoard($boardId), true));
    }

    public static function getFlashSizes($boardId, $json = false)
    {
        $result = (new self())->getValidFlashSizes($boardId);
        return $json ? json_encode($result) : $result;
    }

    public function getValidFlashSizes($boardId)
    {
        $result = [];
        if ($boardId == "JSON_DEFINED") {
            return $result;
        }
        $this->validFlashSizes[$boardId] = json_decode(FlashSizes::getFlashSizes($this->getBoard($boardId), true));
        return $this->validFlashSizes[$boardId];
    }

    public function validFlashSize($flashSizeId, $boardId): bool
    {
        if (!isset($this->validFlashSizes[$boardId])) {
            $this->getValidFlashSizes($boardId);
        }
        return in_array($flashSizeId, $this->validFlashSizes[$boardId]);
    }

    public function getOptionsByBoard($board): array
    {
        $options = [];
        GPIO::init();
        $cpu = $this->getCpuByGpio($board->GPIO);
        $format = $this->getFormatByGpio($board->GPIO);
        if (isset($this->definition->FLASH)) {
            $this->flashSize = $this->definition->FLASH;
        }
        foreach ($board->GPIO as $i => $gpio) {
            if ($i == 13 && !in_array($cpu, [CPU::ESP32, CPU::ESP32C3, CPU::ESP32C5, CPU::ESP32C6, CPU::ESP32S2, CPU::ESP32S3])) {
                if ($gpio > 0 && $gpio != 15) {
                    if ($gpio == GPIO::ADC_PIN) {
                        $options = array_merge($options, GPIO::OPTION["ADC Pin"]);
                    } elseif ($gpio == 2 || $gpio == 4736) {
                        $options = array_merge($options, ["SUPLA_NTC_10K"]);
                    } else {
                        $options = array_merge($options, ["SUPLA_ANALOG_READING_MAP"]);
                    }
                }
            } elseif ($cpu == CPU::ESP8266 && ($i == 6 || $i == 7)) {
                continue;
            } else {
                $options = array_merge($options, GPIO::options($format, $gpio, $cpu, Options::get()->getGpioRules()) ?? []);
            }
        }
        if (count($board->GPIO) == 13) {
            if (isset($board->FLAG) && $board->FLAG > 0 && $board->FLAG != 15) {
                if ($board->FLAG == 2) {
                    $options = array_merge($options, ["SUPLA_NTC_10K"]);
                } else {
                    $options = array_merge($options, ["SUPLA_ANALOG_READING_MAP"]);
                }
            }
        }
        if (isset($board->COND)) {
            $options = array_merge($options, ["SUPLA_CONDITIONS"]);
            foreach ($board->COND as $condition) {
                Condition::addOptions($options, $condition);
            }
        }
        if (isset($board->MCP23017)) {
            $options = array_merge($options, ["SUPLA_MCP23017"]);
        }
        if (isset($board->PCF8574)) {
            $options = array_merge($options, ["SUPLA_PCF8574"]);
        }
        if (isset($board->PCF8575)) {
            $options = array_merge($options, ["SUPLA_PCF8575"]);
        }
        if (isset($board->BUILD)) {
            foreach ($board->BUILD as $buildOption) {
                //if(in_array($buildOption, Options::get()->getBuild()))
                //{
                $options = array_merge($options, [$buildOption]);
                //}
            }
        }
        //		if($result)
        //		{
        $options = array_merge($options, ["SUPLA_EXCLUDE_LITTLEFS_CONFIG", "SUPLA_DISABLE_LOGS"]);
        $tmp = array_unique($options);
        // $options = [["name" => "SUPLA_TEMPLATE_BOARD_JSON", "checked" => true]];
        $options = [];
        foreach ($tmp as $option) {
            $options[] = ["name" => $option, "checked" => true];
        }
        //		}
        return $options;
    }

    public function getFormatByGpio($gpio): ?string
    {
        $format = null;
        if (count($gpio) == 13 && max($gpio) < 256) {
            $format = self::FORMAT_OLD;
        }
        // Długości szablonów jak w Tasmocie i SuplaDeviceGUI: ESP8266 14, C3 22, C5 29, C6 31, ESP32 i S2 36, S3 38
        elseif (in_array(count($gpio), [14, 22, 29, 31, 36, 38])) {
            $format = self::FORMAT_NEW;
        }
        return $format;
    }

    /**
     * Układ z pola CPU szablonu („ESP32-S2”, „esp32s2” …); null — wartość nieznana.
     */
    public static function cpuFromField(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $key = preg_replace('/[^A-Z0-9]/', '', strtoupper($value));
        foreach (array_keys(self::CPU_LENGTHS) as $cpu) {
            if (preg_replace('/[^A-Z0-9]/', '', $cpu) === $key) {
                return $cpu;
            }
        }

        return null;
    }

    /**
     * Układ szablonu: pole CPU, gdy pasuje do liczby pozycji GPIO, inaczej według samej długości.
     */
    public function getCpuByDefinition(object $definition): string
    {
        $gpio = isset($definition->GPIO) && is_array($definition->GPIO) ? $definition->GPIO : [];
        $field = self::cpuFromField($definition->CPU ?? null);

        return $field !== null && in_array(count($gpio), self::CPU_LENGTHS[$field], true) ? $field : $this->getCpuByGpio($gpio);
    }

    public function getCpuByGpio($gpio): string
    {
        $cpu = CPU::ESP8285;
        if (count($gpio) == 13) {
            if ($gpio[6] == 0 && $gpio[7] == 0) {
                $cpu = CPU::ESP8266;
            }
        } elseif (count($gpio) == 14) {
            if ($gpio[6] == 0 && $gpio[7] == 0) {
                $cpu = CPU::ESP8266;
            }
        } elseif (count($gpio) == 22) {
            $cpu = CPU::ESP32C3;
        } elseif (count($gpio) == 29) {
            $cpu = CPU::ESP32C5;
        } elseif (count($gpio) == 31) {
            $cpu = CPU::ESP32C6;
        }
        // 36 pozycji ma także szablon ESP32-S2 — z samej długości nie da się ich odróżnić, przyjmowany jest ESP32
        elseif (count($gpio) == 36) {
            $cpu = CPU::ESP32;
        } elseif (count($gpio) == 38) {
            $cpu = CPU::ESP32S3;
        }
        return $cpu;
    }

    public function getBoard($boardId): string
    {
        $cpu = CPU::ESP8285;
        if (isset($this->available[$boardId])) {
            $board = json_decode($this->available[$boardId]);
            $cpu = $this->getCpuByGpio($board->GPIO);
        }
        return $cpu;
    }

    public function getBoardForBuild($boardId)
    {
        return $this->translateBoard($this->getBoard($boardId));
    }

    public function getBoardOptions($boardId): array
    {
        $result = [];
        if (isset($this->available[$boardId])) {
            $board = json_decode($this->available[$boardId]);
            $cpu = $this->getCpuByGpio($board->GPIO);
            $options = $this->getOptionsByBoard($board);
            $flashSize = null;
            if (isset($board->FLASH) && $board->FLASH) {
                if ((new FlashSizes())->validFlashSize("eesz=" . $board->FLASH)) {
                    $flashSize = "eesz=" . $board->FLASH;
                } elseif ((new FlashSizes())->validFlashSize("PartitionScheme=" . $board->FLASH)) {
                    $flashSize = "PartitionScheme=" . $board->FLASH;
                }
            }
            $result = [
                "options" => $options,
                "cpu" => [["name" => $cpu, "id" => "cpu=" . $cpu]],
                "cpuFreq" => json_decode(Board::getCpuFrequency($this->getBoard($boardId), true)),
                "flashSize" => json_decode(FlashSizes::getFlashSizes($this->getBoard($boardId), true)),
                "flashSizeSelected" => $flashSize ?? "",
            ];
        }
        return $result;
    }

    public static function translateFromOld2New(object $jsonDefinition): object
    {
        $jsonBoard = new self();
        if ($jsonBoard->getFormatByGpio($jsonDefinition->GPIO) == self::FORMAT_OLD) {
            if (!isset($jsonDefinition->FLAG)) {
                $jsonDefinition->FLAG = 0;
            }
            $jsonDefinition->GPIO = GPIO::translateFromOld2New($jsonDefinition->GPIO, $jsonDefinition->FLAG);
            $jsonDefinition->FLAG = 0;
            return $jsonDefinition;
        }
        return $jsonDefinition;
    }
}
