<?php

namespace arduino_cli;

use page\Html;

use function array_keys;
use function array_merge;
use function array_splice;
use function ceil;
use function max;
use function array_unique;
use function count;
use function in_array;
use function is_array;
use function is_scalar;
use function json_decode;
use function json_encode;
use function is_object;
use function is_string;
use function nl2br;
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

    const FORMAT_OLD = "OLD";
    const FORMAT_NEW = "NEW";
    const FORMAT_OLD_GG = "OLD (GUI Generic)";
    const FORMAT_NEW_GG = "NEW (GUI Generic)";
    const BTNACTION = ["ON", "OFF", "TOGGLE"];
    /** Najwięcej wierszy w kolumnie tabeli GPIO (tyle, ile pozycji ma szablon ESP8266) */
    const GPIO_ROWS = 14;
    /** Układ → możliwe liczby pozycji GPIO w szablonie (36 mają ESP32 i ESP32-S2) */
    const CPU_LENGTHS = [
        CPU::ESP8266 => [13, 14],
        CPU::ESP8285 => [13, 14],
        CPU::ESP32 => [36],
        CPU::ESP32S2 => [36],
        CPU::ESP32C3 => [22],
        CPU::ESP32C5 => [29],
        CPU::ESP32C6 => [31],
        CPU::ESP32S3 => [38],
    ];
    protected $format = null;
    protected $cpu = null;
    protected $errors = "";
    protected $success = "";
    protected array $details = [];
    protected object $definition;
    protected array $options = [];
    private array $validBoards = [];
    protected array $expanderFunction = [1 => "RELAY", 2 => "BUTTON"];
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

    protected function __clone()
    {
    }

    public static function get(): JsonBoard
    {
        $cls = static::class;
        if(!isset(self::$instances[$cls])) {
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
        if(is_object($definition)) {
            $this->definition = $definition;
            if($this->checkBoard()) {
                $this->success = F("Definicja płytki w JSON:");
            }
            else {
                $this->errors = F("BŁĄD: Nieprawidłowa definicja płytki w JSON.");
            }
        }
        else {
            $this->errors = F("BŁĄD: Nieprawidłowa definicja JSON.");
        }
        if(!empty($this->success)) {
            $result = [
                "success" => Html::span($this->success, "style='color:green;'"),
                "details" => Html::span(nl2br(implode("", $this->details)), "style='font-size:15px;'"),
                "options" => $this->options,
                "cpu" => json_decode(Board::getBoardCpu($this->cpu, true)),
                "cpuFreq" => json_decode(Board::getCpuFrequency($this->cpu, true)),
                "flashSize" => json_decode(FlashSizes::getFlashSizes($this->cpu, true)),
                "flashSizeSelected" => $this->flashSize ?? "",
                // Układ z definicji — formularz blokuje opcje na nim niedostępne
                "soc" => BoardCatalog::current()->soc(is_string($this->cpu) ? $this->cpu : ""),
            ];
        }
        elseif(!empty($this->errors)) {
            $result = [
                "error" => Html::span($this->errors, "style='color:red;'"),
                "details" => Html::span(nl2br(implode("", $this->details)), "style='font-size:15px;'"),
            ];
        }
        return $result;
    }

    protected function checkBoard(): bool
    {
        $result = true;
        $format = '';
        if(!isset($this->definition->NAME) || !isset($this->definition->GPIO)) {
            $this->details[] = F("Brakuje podstawowych parametrów");
            return false;
        }
        $addedFlag = false;
        if(count(
                $this->definition->GPIO
            ) == 13 && !isset($this->definition->FLAG) && !isset($this->definition->BTNADC)) {
            $this->definition->FLAG = 0;
            $addedFlag = true;
        }
        $this->format = $this->getFormatByGpio($this->definition->GPIO);
        if(is_null($this->format)) {
            $this->details[] = F("Błędna definicja GPIO");
            return false;
        }
        if(isset($this->definition->BTNADC) || isset($this->definition->COND) || !isset($this->definition->FLAG) || !isset($this->definition->BASE) || $addedFlag) {
            $format = ($this->format == self::FORMAT_NEW ? self::FORMAT_NEW_GG : self::FORMAT_OLD_GG);
        }
        // Pole CPU (rozszerzenie buildera) wskazuje układ, którego nie da się poznać po długości szablonu (36: ESP32 albo S2)
        $gpioCount = is_array($this->definition->GPIO) ? count($this->definition->GPIO) : 0;
        if(isset($this->definition->CPU)) {
            $cpuField = self::cpuFromField($this->definition->CPU);
            if($cpuField === null) {
                $this->details[] = sprintf(F("Nieznany układ w polu CPU: %s"), is_string($this->definition->CPU) ? $this->definition->CPU : json_encode($this->definition->CPU));
                return false;
            }
            if(!in_array($gpioCount, self::CPU_LENGTHS[$cpuField], true)) {
                $this->details[] = sprintf(F("Pole CPU (%s) nie pasuje do liczby pozycji GPIO (%d)"), $cpuField, $gpioCount);
                return false;
            }
        }
        $this->cpu = $this->getCpuByDefinition($this->definition);
        $this->details[] = F("Nazwa") . ": " . Html::b($this->definition->NAME) . "\n";
        $this->details[] = F("Format JSON") . ": " . F($format) . "\n";
        $this->details[] = "CPU: " . Html::b($this->cpu) . "\n";
        if($gpioCount == 36 && !isset($this->definition->CPU)) {
            $this->details[] = F("36 pozycji GPIO — przyjęto ESP32; dla ESP32-S2 dopisz \"CPU\":\"ESP32-S2\"") . "\n";
        }
        if(isset($this->definition->FLASH) && $this->definition->FLASH) {
            if((new FlashSizes())->validFlashSize("eesz=" . $this->definition->FLASH)) {
                $this->flashSize = "eesz=" . $this->definition->FLASH;
            }
            elseif((new FlashSizes())->validFlashSize("PartitionScheme=" . $this->definition->FLASH)) {
                $this->flashSize = "PartitionScheme=" . $this->definition->FLASH;
            }
            if($this->flashSize) {
                $this->details[] = "Flash Size: " . Html::b(FlashSizes::getSizeName($this->flashSize)) . "\n";
            }
        }

        // Komórki tabeli GPIO (pin, funkcja) — wypisywane w kolumnach po maksymalnie GPIO_ROWS wierszy
        $gpioCells = [];
        GPIO::init();
        foreach($this->definition->GPIO as $i => $gpio) {
            if($i == 13 && !in_array($this->cpu, [CPU::ESP32, CPU::ESP32C3, CPU::ESP32C5, CPU::ESP32C6, CPU::ESP32S2, CPU::ESP32S3])) {
                $function = GPIO::A0[$this->format][$gpio] ?? $gpio;
                if($gpio > 0 && $gpio != 15) {
                    if($gpio == GPIO::ADC_PIN) {
                        $this->options = array_merge($this->options, GPIO::OPTION["ADC Pin"]);
                    }
                    elseif($gpio == 2 || $gpio == 4736) {
                        $this->options = array_merge($this->options, ["SUPLA_NTC_10K"]);
                    }
                    else {
                        $this->options = array_merge($this->options, ["SUPLA_ANALOG_READING_MAP"]);
                    }
                }
            }
            elseif($this->cpu == CPU::ESP8266 && ($i == 6 || $i == 7)) {
                continue;
            }
            else {
                $function = GPIO::getFunction($this->format, $gpio, $this->cpu);
                if(GPIO::isRegistered($this->format, $gpio, $this->cpu)) {
                    if(isset(GPIO::OPTION[$function])) {
                        $this->options = array_merge($this->options, GPIO::OPTION[$function]);
                    }
                    else {
                        $result = false;
                        $function .= " <em style='color:red;'>(" . F("brak obsługi") . "!)</em>";
                    }
                }
                else {
                    $result = false;
                    $function .= " <em style='color:red;'>(" . F("brak obsługi") . "!!!)</em>";
                }
            }
            $gpioCells[] = [GPIO::NAME[$this->cpu][$i], $function];
        }
        if(count($this->definition->GPIO) == 13) {
            if(isset($this->definition->FLAG)) {
                $gpioCells[] = [GPIO::NAME[$this->cpu][13], GPIO::A0[$this->format][$this->definition->FLAG] ?? $this->definition->FLAG];
                if($this->definition->FLAG > 0 && $this->definition->FLAG != 15) {
                    if($this->definition->FLAG == 2) {
                        $this->options = array_merge($this->options, ["SUPLA_NTC_10K"]);
                    }
                    else {
                        $this->options = array_merge($this->options, ["SUPLA_ANALOG_READING_MAP"]);
                    }
                }
            }
            elseif(isset($this->definition->BTNADC)) {
                $gpioCells[] = [GPIO::NAME[$this->cpu][13], F("Analog Button")];
            }
        }
        $this->details[] = self::gpioTable($gpioCells);
        // Dodatkowe sekcje (przyciski analogowe, warunki, ekspandery) — osobna tabela pod GPIO
        $extraStart = count($this->details);
        if(isset($this->definition->BTNADC)) {
            $detail = "<tr><td colspan='2'><b>" . F("Analog Buttons") . ":</b></td></tr>";
            $this->details[] = $detail;
            $index = 0;
            $action = strtolower(F(self::BTNACTION[2]));
            foreach($this->definition->BTNADC as $btnAdc) {
                $index++;
                if($btnAdc > 0) {
                    if(isset($this->definition->BTNACTION)) {
                        $action = strtolower(F(self::BTNACTION[$this->definition->BTNACTION[$index - 1]]));
                    }
                    $detail = "<tr><td>" . "#Button " . $index . ":</td><td>" . $btnAdc . " <em>($action)</em></td></tr>";
                    $this->details[] = $detail;
                }
            }
        }
        if(isset($this->definition->COND)) {
            $this->options = array_merge($this->options, ["SUPLA_CONDITIONS"]);
            $detail = "<tr><td colspan='2'><b>" . F("Conditions") . ":</b></td></tr>";
            $this->details[] = $detail;
            foreach($this->definition->COND as $condition) {
                Condition::addOptions($this->options, $condition);
                $conditionDetails = sprintf(
                    "%s %s #%s:%s%s",
                    F(Condition::getConditionDesc($condition[4])),
                    F(Condition::getTypeDesc($condition[2])),
                    $condition[3],
                    $condition[5] !== "" ? " ON: " . $condition[5] : "",
                    $condition[6] !== "" ? " OFF: " . $condition[6] : ""
                );
                $detail = "<tr><td>#" . F(
                        Condition::getTypeExecuitiveDesc($condition[0])
                    ) . " " . ($condition[1] + 1) . "</td><td>$conditionDetails</td></tr>";
                $this->details[] = $detail;
            }
        }

        if(isset($this->definition->MCP23017)) {
            $this->options = array_merge($this->options, ["SUPLA_MCP23017"]);
            $detail = "<tr><td colspan='2'><b>" . F("MCP23017") . ":</b></td></tr>";
            // @TODO sprawdzenie poprawności definicji
            $detail .= $this->getExpanderDetails($this->definition->MCP23017);
            $this->details[] = $detail;
        }
        if(isset($this->definition->PCF8574)) {
            $this->options = array_merge($this->options, ["SUPLA_PCF8574"]);
            $detail = "<tr><td colspan='2'><b>" . F("PCF8574") . ":</b></td></tr>";
            // @TODO sprawdzenie poprawności definicji
            $detail .= $this->getExpanderDetails($this->definition->PCF8574);
            $this->details[] = $detail;
        }
        if(isset($this->definition->PCF8575)) {
            $this->options = array_merge($this->options, ["SUPLA_PCF8575"]);
            $detail = "<tr><td colspan='2'><b>" . F("PCF8575") . ":</b></td></tr>";
            // @TODO sprawdzenie poprawności definicji
            $detail .= $this->getExpanderDetails($this->definition->PCF8575);
            $this->details[] = $detail;
        }
        if(isset($this->definition->BUILD)) {
            foreach($this->definition->BUILD as $buildOption) {
                if(in_array($buildOption, Options::get()->getBuild())) {
                    $this->options = array_merge($this->options, [$buildOption]);
                }
            }
        }
        if(count($this->details) > $extraStart) {
            array_splice($this->details, $extraStart, 0, ["<table class='json-board'>"]);
            $this->details[] = "</table>";
        }
        if($this->format == self::FORMAT_OLD) {
            $definition = self::translateFromOld2New($this->definition);
            unset($definition->FLAG, $definition->BASE);
            $this->details[] = "\n" . "<b>" . F("Format JSON") . "</b> NEW (GUI Generic):" . "\n" . json_encode(
                    $definition
                ) . "\n";
        }
        if(!$result) {
            $this->details[] = "\n" . F("Nie wszystkie zdefiniowane funkcje mają aktualnie wsparcie w GUI Generic.");
            $this->details[] = "\n" . F("Zaznaczone funkcje mogą nie działać w module lub działać nieprawidłowo.");
        }
        $this->details[] = "\n" . F("Możesz teraz dodać swoje opcje i wygenerować GUI Generic.");
        $options = array_unique($this->options);
        // $this->options = [["name" => "SUPLA_TEMPLATE_BOARD_JSON", "checked" => true]];
        $this->options = [];
        foreach($options as $option) {
            $this->options[] = ["name" => $option, "checked" => true];
        }
        return true;
    }

    /**
     * Tabela GPIO szablonu: kolumny po maksymalnie GPIO_ROWS wierszy (jak ESP8266), wypełniane od góry, kolumna po kolumnie.
     *
     * @param list<array{0: string, 1: mixed}> $cells pin i funkcja
     */
    private static function gpioTable(array $cells): string
    {
        $count = count($cells);
        $columns = max(1, (int) ceil($count / self::GPIO_ROWS));
        $rows = (int) ceil($count / $columns);
        $html = "<table class='json-board'><tr><th colspan='" . (2 * $columns) . "'>GPIO:</th></tr>";
        for($row = 0; $row < $rows; $row++) {
            $html .= "<tr>";
            for($column = 0; $column < $columns; $column++) {
                $cell = $cells[$column * $rows + $row] ?? null;
                $html .= $cell === null
                    ? "<td class='pin'></td><td></td>"
                    : "<td class='pin'>#" . $cell[0] . "</td><td>" . (is_scalar($cell[1]) ? (string) $cell[1] : '') . "</td>";
            }
            $html .= "</tr>";
        }

        return $html . "</table>";
    }

    protected function getExpanderDetails($expanderJSON): string
    {
        $expanderDetails = [];
        $detail = "";
        foreach($expanderJSON as $expander) {
            foreach($expander as $expanderData) {
                if(is_array($expanderData) || !$expanderData) {
                    continue;
                }
                $expanderDetails[$expander[0][0]][$expanderData] = $this->expanderFunction[$expander[0][1]] ?? $expander[0][1];
            }
        }
        foreach($expanderDetails as $key => $expander) {
            $detail .= "<tr><td>I2C:</td><td> 0x2" . $key . "</td></tr>";
            foreach($expander as $keyData => $expanderData) {
                $detail .= "<tr><td>#$keyData:</td><td>" . F($expanderData) . "</td></tr>";
            }
        }
        return $detail;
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
        if($boardId == "JSON_DEFINED") {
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
        if($boardId == "JSON_DEFINED") {
            return $result;
        }
        $this->validFlashSizes[$boardId] = json_decode(FlashSizes::getFlashSizes($this->getBoard($boardId), true));
        return $this->validFlashSizes[$boardId];
    }

    public function validFlashSize($flashSizeId, $boardId): bool
    {
        if(!isset($this->validFlashSizes[$boardId])) {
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
        if(isset($this->definition->FLASH)) {
            $this->flashSize = $this->definition->FLASH;
        }
        foreach($board->GPIO as $i => $gpio) {
            if($i == 13 && !in_array($cpu, [CPU::ESP32, CPU::ESP32C3, CPU::ESP32C5, CPU::ESP32C6, CPU::ESP32S2, CPU::ESP32S3])) {
                if($gpio > 0 && $gpio != 15) {
                    if($gpio == GPIO::ADC_PIN) {
                        $options = array_merge($options, GPIO::OPTION["ADC Pin"]);
                    }
                    elseif($gpio == 2 || $gpio == 4736) {
                        $options = array_merge($options, ["SUPLA_NTC_10K"]);
                    }
                    else {
                        $options = array_merge($options, ["SUPLA_ANALOG_READING_MAP"]);
                    }
                }
            }
            elseif($cpu == CPU::ESP8266 && ($i == 6 || $i == 7)) {
                continue;
            }
            else {
                $function = GPIO::getFunction($format, $gpio, $cpu);
                if(isset(GPIO::OPTION[$function])) {
                    $options = array_merge($options, GPIO::OPTION[$function]);
                }
            }
        }
        if(count($board->GPIO) == 13) {
            if(isset($board->FLAG) && $board->FLAG > 0 && $board->FLAG != 15) {
                if($board->FLAG == 2) {
                    $options = array_merge($options, ["SUPLA_NTC_10K"]);
                }
                else {
                    $options = array_merge($options, ["SUPLA_ANALOG_READING_MAP"]);
                }
            }
        }
        if(isset($board->COND)) {
            $options = array_merge($options, ["SUPLA_CONDITIONS"]);
            foreach($board->COND as $condition) {
                Condition::addOptions($options, $condition);
            }
        }
        if(isset($board->MCP23017)) {
            $options = array_merge($options, ["SUPLA_MCP23017"]);
        }
        if(isset($board->PCF8574)) {
            $options = array_merge($options, ["SUPLA_PCF8574"]);
        }
        if(isset($board->PCF8575)) {
            $options = array_merge($options, ["SUPLA_PCF8575"]);
        }
        if(isset($board->BUILD)) {
            foreach($board->BUILD as $buildOption) {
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
        foreach($tmp as $option) {
            $options[] = ["name" => $option, "checked" => true];
        }
        //		}
        return $options;
    }

    public function getFormatByGpio($gpio): ?string
    {
        $format = null;
        if(count($gpio) == 13 && max($gpio) < 256) {
            $format = self::FORMAT_OLD;
        }
        // Długości szablonów jak w Tasmocie i SuplaDeviceGUI: ESP8266 14, C3 22, C5 29, C6 31, ESP32 i S2 36, S3 38
        elseif(in_array(count($gpio), [14, 22, 29, 31, 36, 38])) {
            $format = self::FORMAT_NEW;
        }
        return $format;
    }

    /**
     * Układ z pola CPU szablonu („ESP32-S2”, „esp32s2” …); null — wartość nieznana.
     */
    public static function cpuFromField(mixed $value): ?string
    {
        if(!is_string($value)) {
            return null;
        }
        $key = preg_replace('/[^A-Z0-9]/', '', strtoupper($value));
        foreach(array_keys(self::CPU_LENGTHS) as $cpu) {
            if(preg_replace('/[^A-Z0-9]/', '', $cpu) === $key) {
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
        if(count($gpio) == 13) {
            if($gpio[6] == 0 && $gpio[7] == 0) {
                $cpu = CPU::ESP8266;
            }
        }
        elseif(count($gpio) == 14) {
            if($gpio[6] == 0 && $gpio[7] == 0) {
                $cpu = CPU::ESP8266;
            }
        }
        elseif(count($gpio) == 22) {
            $cpu = CPU::ESP32C3;
        }
        elseif(count($gpio) == 29) {
            $cpu = CPU::ESP32C5;
        }
        elseif(count($gpio) == 31) {
            $cpu = CPU::ESP32C6;
        }
        // 36 pozycji ma także szablon ESP32-S2 — z samej długości nie da się ich odróżnić, przyjmowany jest ESP32
        elseif(count($gpio) == 36) {
            $cpu = CPU::ESP32;
        }
        elseif(count($gpio) == 38) {
            $cpu = CPU::ESP32S3;
        }
        return $cpu;
    }

    public function getBoard($boardId): string
    {
        $cpu = CPU::ESP8285;
        if(isset($this->available[$boardId])) {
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
        if(isset($this->available[$boardId])) {
            $board = json_decode($this->available[$boardId]);
            $cpu = $this->getCpuByGpio($board->GPIO);
            $options = $this->getOptionsByBoard($board);
            $flashSize = null;
            if(isset($board->FLASH) && $board->FLASH) {
                if((new FlashSizes())->validFlashSize("eesz=" . $board->FLASH)) {
                    $flashSize = "eesz=" . $board->FLASH;
                }
                elseif((new FlashSizes())->validFlashSize("PartitionScheme=" . $board->FLASH)) {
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
        if($jsonBoard->getFormatByGpio($jsonDefinition->GPIO) == self::FORMAT_OLD) {
            if(!isset($jsonDefinition->FLAG)) {
                $jsonDefinition->FLAG = 0;
            }
            $jsonDefinition->GPIO = GPIO::translateFromOld2New($jsonDefinition->GPIO, $jsonDefinition->FLAG);
            $jsonDefinition->FLAG = 0;
            return $jsonDefinition;
        }
        return $jsonDefinition;
    }
}
