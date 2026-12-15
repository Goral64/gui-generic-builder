<?php

namespace arduino_cli;

use App\Firmware\FlashSizes;
use App\Firmware\Soc;

use App\State\StateStore;

use function array_map;
use function array_values;
use function is_string;

/**
 * @author Goral64
 */
class Board
{
    use BoardTrait;

    const ESP8266 = "esp8266:esp8266:generic";
    const ESP8285 = "esp8266:esp8266:esp8285";
    const ESP32 = "esp32:esp32:d32";
    //const ESP32 = "esp32:esp32:esp32";
    const ESP32C3 = "esp32:esp32:esp32c3";
    const ESP32C6 = "esp32:esp32:esp32c6";
    //const ESP32H2 = "esp32:esp32:esp32h2";
    const ESP32S2 = "esp32:esp32:esp32s2";
    const ESP32S3 = "esp32:esp32:esp32s3";
    /** @var array<string, array{id: string, details: array<mixed>}> nazwa w formularzu => płytka */
    private $boards = [];

    /**
     * Płytki formularza z katalogu (BoardCatalog: rdzenie, builder.json trybu, ustawienia panelu).
     * Stałe powyżej to dotychczasowe FQBN — używane przez szablony płytek JSON i zamówienia sprzed katalogu.
     */
    public function __construct()
    {
        $this->boards = BoardCatalog::current()->formBoards();
    }

    public function validBoard($boardId)
    {
        return is_string($boardId) && BoardCatalog::current()->isFormBoard($boardId);
    }

    public static function getBoards()
    {
        return (new self())->boards;
    }

    public function getValidCpuFrequency($boardId)
    {
        return is_string($boardId) && BoardCatalog::current()->hasCpuFrequency($boardId) ? [true] : [];
    }

    public function getValidBoards()
    {
        return array_values(array_map(static fn(array $board): string => $board['id'], $this->boards));
    }

    public function getValidFlashSizes($boardId)
    {
        return FlashSizes::getFlashSizes($boardId);
    }

    public function getValidBoardCpu($boardId)
    {
        if(!is_string($boardId) || $boardId == "JSON_DEFINED") {
            return [];
        }
        // Etykieta układu (np. ESP32-C3) — z katalogu płytek, także dla etykiety CPU z szablonu
        $soc = BoardCatalog::current()->soc($boardId);

        return $soc === '' ? [] : [["name" => Soc::label($soc), "id" => "cpu=" . Soc::label($soc)]];
    }

    public function getBoardOptions($boardId)
    {
        return [
            "options" => [],
            "cpu" => Board::getBoardCpu($boardId),
            "cpuFreq" => \json_decode(Board::getCpuFrequency($boardId, true)),
            "flashSize" => \json_decode(FlashSizes::getFlashSizes($boardId, true)),
            "flashSizeSelected" => "",
        ];
    }

    /**
     * Wersja esptool_py wymagana przez zainstalowany rdzeń dla płytki (z katalogu płytek: board details →
     * tools_dependencies) albo null. Zależy od wersji rdzenia ESP32 wybranej w panelu.
     */
    public static function esptoolVersion(string $fqbn): ?string
    {
        return self::toolVersion($fqbn, 'esptool_py');
    }

    /**
     * Wersja narzędzia rdzenia (tools_dependencies płytki, np. esp32s2-libs) z zapisanego katalogu płytek; null,
     * gdy płytki albo narzędzia nie ma.
     */
    public static function toolVersion(string $fqbn, string $name): ?string
    {
        foreach(StateStore::shared()->get(StateStore::ARDUINO_BOARDS) ?? [] as $board) {
            $details = is_array($board) ? ($board['details'] ?? null) : null;
            if(!is_array($board) || ($board['id'] ?? null) !== $fqbn || !is_array($details) || !is_array($details['tools_dependencies'] ?? null)) {
                continue;
            }
            foreach($details['tools_dependencies'] as $tool) {
                if(is_array($tool) && ($tool['name'] ?? null) === $name && is_string($tool['version'] ?? null)) {
                    return $tool['version'];
                }
            }
        }

        return null;
    }

    public static function getBoardIdFromBuildBoard(string $buildBoard): string
    {
        $tmp = explode(":", $buildBoard);
        return implode(":", array_slice($tmp, 0, 3));
    }
}

