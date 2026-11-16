<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use App\Firmware\Soc;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Układ płytki z FQBN albo etykiety CPU — identyfikatory zgodne z polem „soc” w builder.json.
 */
final class SocTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function plytki(): iterable
    {
        yield 'ESP8266 z FQBN' => ['esp8266:esp8266:generic', 'esp8266'];
        yield 'ESP8285 z FQBN' => ['esp8266:esp8266:esp8285', 'esp8285'];
        yield 'ESP32 (d32) z opcjami' => ['esp32:esp32:d32:PartitionScheme=min_spiffs', 'esp32'];
        yield 'ESP32-C3 z FQBN' => ['esp32:esp32:esp32c3', 'esp32c3'];
        yield 'ESP32-S3 z opcjami' => ['esp32:esp32:esp32s3:PartitionScheme=min_spiffs', 'esp32s3'];
        yield 'etykieta ESP32-C6' => ['ESP32-C6', 'esp32c6'];
        yield 'etykieta ESP8266' => ['ESP8266', 'esp8266'];
        yield 'nowy układ z FQBN (reguła)' => ['esp32:esp32:esp32h2', 'esp32h2'];
        yield 'nieznana płytka' => ['esp32:esp32:m5stack_core', ''];
        yield 'pusta' => ['', ''];
        yield 'definicja użytkownika' => ['JSON_DEFINED', ''];
    }

    #[DataProvider('plytki')]
    public function testUkladPlytki(string $board, string $soc): void
    {
        self::assertSame($soc, Soc::of($board));
    }

    public function testNazwaUkladu(): void
    {
        self::assertSame('ESP32-C3', Soc::label('esp32c3'));
        self::assertSame('ESP32-C5', Soc::label('esp32c5'));
        self::assertSame('ESP32-P4', Soc::label('esp32p4'));
        self::assertSame('nieznany', Soc::label('nieznany'));
    }
}
