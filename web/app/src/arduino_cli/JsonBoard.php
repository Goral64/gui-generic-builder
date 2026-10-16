<?php

namespace arduino_cli;

use page\Html;

use function array_merge;
use function array_unique;
use function count;
use function json_decode;
use function json_encode;
use function nl2br;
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
        if($this->definition = json_decode($json)) {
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
        $this->cpu = $this->getCpuByGpio($this->definition->GPIO);
        $this->details[] = F("Nazwa") . ": " . Html::b($this->definition->NAME) . "\n";
        $this->details[] = F("Format JSON") . ": " . F($format) . "\n";
        $this->details[] = "CPU: " . Html::b($this->cpu) . "\n";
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

        $this->details[] = "<table align='center'><tr><th colspan='2'>GPIO:</th></tr>";
        GPIO::init();
        foreach($this->definition->GPIO as $i => $gpio) {
            if($i == 13 && !in_array($this->cpu, [CPU::ESP32, CPU::ESP32C3, CPU::ESP32C6, CPU::ESP32S2, CPU::ESP32S3])) {
                $function = GPIO::A0[$this->format][$gpio] ?? $gpio;
                if($gpio > 0 && $gpio != 15) {
                    if($gpio == 2 || $gpio == 4736) {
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
                $function = GPIO::IO[$this->format][$gpio] ?? $gpio;
                if(isset(GPIO::getRegistered()[$this->format][$gpio])) {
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
            $detail = "<tr><td>" . "#" . GPIO::NAME[$this->cpu][$i] . "</td><td>" . $function . "</td></tr>";
            $this->details[] = $detail;
        }
        if(count($this->definition->GPIO) == 13) {
            if(isset($this->definition->FLAG)) {
                $detail = "<tr><td>" . "#" . GPIO::NAME[$this->cpu][13] . "</td><td>" . (GPIO::A0[$this->format][$this->definition->FLAG] ?? $this->definition->FLAG) . "</td></tr>";
                $this->details[] = $detail;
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
                $detail = "<tr><td>" . "#" . GPIO::NAME[$this->cpu][13] . "</td><td>" . F(
                        "Analog Button"
                    ) . "</td></tr>";
                $this->details[] = $detail;
            }
        }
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
        $this->details[] = "</table>";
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
            if($i == 13 && !in_array($cpu, [CPU::ESP32, CPU::ESP32C3, CPU::ESP32C6, CPU::ESP32S2, CPU::ESP32S3])) {
                if($gpio > 0 && $gpio != 15) {
                    if($gpio == 2 || $gpio == 4736) {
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
                $function = GPIO::IO[$format][$gpio] ?? $gpio;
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
        elseif(in_array(count($gpio), [14, 22, 36, 43, 45])) {
            $format = self::FORMAT_NEW;
        }
        return $format;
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
        elseif(count($gpio) == 36) {
            $cpu = CPU::ESP32;
        }
        elseif(count($gpio) == 22) {
            $cpu = CPU::ESP32C3;
        }
        elseif(count($gpio) == 30)
        {
            $cpu = CPU::ESP32C6;
        }
        elseif(count($gpio) == 43) {
            $cpu = CPU::ESP32S2;
        }
        elseif(count($gpio) == 45) {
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
