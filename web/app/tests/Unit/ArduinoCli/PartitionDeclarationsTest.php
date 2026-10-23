<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use arduino_cli\PartitionDeclarations;
use PHPUnit\Framework\TestCase;

final class PartitionDeclarationsTest extends TestCase
{
    public function testUkladyINazwy(): void
    {
        $partitions = PartitionDeclarations::fromConfig(['PARTITIONS' => [
            'zigbee_zczr_4mb' => ['name' => 'Zigbee 4MB (bez OTA)', 'soc' => ['only' => ['esp32c6', 'esp32c5']], 'en' => ['name' => 'Zigbee 4MB (no OTA)']],
            'duza' => ['name' => 'Duża', 'soc' => ['exclude' => ['esp32c3']]],
            'bez_nazwy' => ['soc' => ['only' => ['esp32c6']]],
            '../zla' => ['name' => 'Zła nazwa pliku'],
        ]]);

        self::assertSame(['zigbee_zczr_4mb', 'duza'], $partitions->forSoc('esp32c6'));
        self::assertSame([], $partitions->forSoc('esp32c3'));
        self::assertSame(['duza'], $partitions->forSoc('esp32'));
        self::assertSame([], $partitions->forSoc('esp8266'), 'tabele partycji tylko dla ESP32');
        self::assertSame('Zigbee 4MB (no OTA)', $partitions->label('zigbee_zczr_4mb', 'en'));
        self::assertSame('Zigbee 4MB (no OTA)', $partitions->label('zigbee_zczr_4mb', 'de'), 'inne języki — nazwa angielska');
        self::assertSame('Zigbee 4MB (bez OTA)', $partitions->label('zigbee_zczr_4mb', 'pl'));
        self::assertSame('Duża', $partitions->label('duza', 'de'), 'brak angielskiej — polska nazwa');
    }

    public function testDomyslneOpisyBezSekcji(): void
    {
        $defaults = PartitionDeclarations::fromConfig(['version' => '26.10.02']);

        self::assertSame(['zigbee_zczr_4mb', 'zigbee_zczr_8mb_ota'], $defaults->forSoc('esp32c6'));
        self::assertSame([], $defaults->forSoc('esp32'));
        self::assertSame('Zigbee 4MB (3.75MB No OTA/128KB SPIFFS)', $defaults->label('zigbee_zczr_4mb', 'de'));
        $own = PartitionDeclarations::fromConfig(['PARTITIONS' => ['inna' => ['name' => 'Inna']]]);
        self::assertSame(['inna'], $own->forSoc('esp32c6'), 'sekcja firmware zastępuje opisy domyślne');
        self::assertSame([], PartitionDeclarations::fromConfig(['PARTITIONS' => []])->forSoc('esp32c6'));
    }

    public function testPlikZIdentyfikatoraPamieci(): void
    {
        self::assertSame('zigbee_zczr_4mb', PartitionDeclarations::fileFromFlashSize('Partitions=zigbee_zczr_4mb'));
        self::assertSame('zigbee_zczr_4mb', PartitionDeclarations::fileFromFlashSize('esp32:esp32:esp32c6:Partitions=zigbee_zczr_4mb'));
        self::assertNull(PartitionDeclarations::fileFromFlashSize('esp32:esp32:esp32c6:PartitionScheme=min_spiffs'));
        self::assertNull(PartitionDeclarations::fileFromFlashSize('esp32:esp32:esp32c6:Partitions=../x'));
    }
}
