<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use arduino_cli\BoardDeclarations;
use PHPUnit\Framework\TestCase;

/**
 * Układy obsługiwane przez firmware: sekcja BOARDS w builder.json, dobór płytki arduino-cli, lista zapasowa.
 */
final class BoardDeclarationsTest extends TestCase
{
    public function testBezSekcjiDotychczasowaLista(): void
    {
        $declarations = BoardDeclarations::fromConfig(['version' => '1.2.3']);

        self::assertFalse($declarations->declared);
        self::assertSame(BoardDeclarations::LEGACY, $declarations->boards);
        self::assertSame('esp32:esp32:d32', $declarations->boards['esp32']);
    }

    public function testSekcjaZDoboremPlytkiIFqbn(): void
    {
        $declarations = BoardDeclarations::fromConfig([BoardDeclarations::SECTION => [
            'esp8266' => [],
            'ESP8285' => [],
            'esp32' => ['fqbn' => 'esp32:esp32:d32'],
            'esp32c5' => [],
            'esp32solo' => ['fqbn' => 'esp32:esp32:esp32da'],
            'atmega' => [],
            'esp32s3' => ['fqbn' => 'zły fqbn'],
        ]]);

        self::assertTrue($declarations->declared);
        self::assertSame([
            'esp8266' => 'esp8266:esp8266:generic',
            'esp8285' => 'esp8266:esp8266:esp8285',
            'esp32' => 'esp32:esp32:d32',
            'esp32c5' => 'esp32:esp32:esp32c5',
            'esp32solo' => 'esp32:esp32:esp32da',
        ], $declarations->boards);
    }

    public function testPustaSekcjaToListaZapasowa(): void
    {
        self::assertFalse(BoardDeclarations::fromConfig([BoardDeclarations::SECTION => []])->declared);
    }
}
