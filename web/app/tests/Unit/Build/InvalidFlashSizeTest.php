<?php

/**
 * GUI-Generic Builder
 * InvalidFlashSizeTest.php — rozpoznawanie zamówień z rozmiarem pamięci z innego układu
 * @author Goral64
 */

declare(strict_types=1);

namespace Tests\Unit\Build;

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
        self::assertSame($oczekiwane, Build::invalidFlashSize($board, $flashSize));
    }
}
