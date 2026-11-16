<?php

/**
 * GUI-Generic Builder
 * InvalidFlashSizeTest.php — rozpoznawanie zamówień z rozmiarem pamięci z innego układu
 * @author Goral64
 */

declare(strict_types=1);

namespace Tests\Unit\Build;

use App\Firmware\OrderValidation;
use arduino_cli\BoardCatalog;
use arduino_cli\Build;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvalidFlashSizeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function pary(): iterable
    {
        yield 'ESP8266 z eesz' => ['esp8266:esp8266:generic:eesz=1M64', 'eesz=1M64', false];
        yield 'ESP32 z PartitionScheme' => ['esp32:esp32:esp32s2:PartitionScheme=min_spiffs', 'PartitionScheme=min_spiffs', false];
        yield 'ESP32 z eesz' => ['esp32:esp32:d32:eesz=1M64', 'eesz=1M64', true];
        yield 'ESP8266 z PartitionScheme' => ['esp8266:esp8266:generic:PartitionScheme=min_spiffs', 'PartitionScheme=min_spiffs', true];
        yield 'brak płytki' => ['', 'eesz=1M64', false];
        yield 'brak rozmiaru' => ['esp32:esp32:d32', '', false];
    }

    #[DataProvider('pary')]
    public function testRozpoznajeNiepasujacyRozmiarPamieci(string $board, string $flashSize, bool $oczekiwane): void
    {
        self::assertSame($oczekiwane, OrderValidation::invalidFlashSize($board, $flashSize));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function paryZRdzeniem(): iterable
    {
        yield 'ESP8285 z 1 MB' => ['esp8266:esp8266:esp8285:eesz=1M64,xtal=160', 'eesz=1M64', false];
        // Rdzeń nie ma 4 MB dla ESP8285 — kompilacja kończyła się błędem „invalid option”
        yield 'ESP8285 z 4 MB' => ['esp8266:esp8266:esp8285:eesz=4M1M,xtal=160', 'eesz=4M1M', true];
        yield 'ESP32 ze schematem z rdzenia' => ['esp32:esp32:d32:PartitionScheme=min_spiffs', 'PartitionScheme=min_spiffs', false];
        yield 'ESP32 ze schematem spoza rdzenia' => ['esp32:esp32:d32:PartitionScheme=nieznany', 'PartitionScheme=nieznany', true];
        yield 'tabela partycji firmware' => ['esp32:esp32:esp32c6:Partitions=zigbee_zczr_4mb', 'Partitions=zigbee_zczr_4mb', false];
        yield 'płytka spoza katalogu' => ['esp8266:esp8266:nieznana:eesz=4M1M', 'eesz=4M1M', false];
    }

    #[DataProvider('paryZRdzeniem')]
    public function testRozpoznajeRozmiarPamieciSpozaRdzenia(string $board, string $flashSize, bool $oczekiwane): void
    {
        $catalog = new BoardCatalog([
            'Generic ESP8285 Module' => ['id' => 'esp8266:esp8266:esp8285', 'details' => ['config_options' => [
                ['option' => 'eesz', 'values' => [['value' => '1M64'], ['value' => '2M64']]],
            ]]],
            'LOLIN D32' => ['id' => 'esp32:esp32:d32', 'details' => ['config_options' => [
                ['option' => 'PartitionScheme', 'values' => [['value' => 'min_spiffs']]],
            ]]],
            'ESP32C6 Dev Module' => ['id' => 'esp32:esp32:esp32c6', 'details' => ['config_options' => []]],
        ], []);

        self::assertSame($oczekiwane, OrderValidation::invalidFlashSize($board, $flashSize, $catalog));
    }
}
