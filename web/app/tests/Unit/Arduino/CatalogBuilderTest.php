<?php

declare(strict_types=1);

namespace Tests\Unit\Arduino;

use App\Arduino\CatalogBuilder;
use App\Firmware\PartitionTable;
use PHPUnit\Framework\TestCase;

final class CatalogBuilderTest extends TestCase
{
    public function testCoresFromArduinoCliJson(): void
    {
        $coreList = ['platforms' => [
            [
                'id' => 'esp32:esp32',
                'installed_version' => '3.1.1',
                'latest_version' => '3.1.2',
                'releases' => ['3.1.1' => ['name' => 'esp32', 'version' => '3.1.1']],
            ],
            ['id' => 'esp8266:esp8266', 'installed_version' => '3.1.2', 'latest_version' => '3.1.2', 'releases' => ['3.1.2' => ['name' => 'esp8266']]],
            ['id' => 'arduino:avr', 'installed_version' => '1.8.6', 'latest_version' => '1.8.6', 'releases' => []],
        ]];

        // Bez listy wydań (brak sieci): do wyboru zainstalowana i najnowsza z `core list`
        self::assertSame([
            'esp32' => ['id' => 'esp32:esp32', 'installed' => '3.1.1', 'latest' => '3.1.2', 'available' => ['3.1.1', '3.1.2'], 'base' => ''],
            'esp8266' => ['id' => 'esp8266:esp8266', 'installed' => '3.1.2', 'latest' => '3.1.2', 'available' => ['3.1.2'], 'base' => ''],
            'arduino' => ['id' => 'arduino-cli', 'installed' => '1.1.1', 'latest' => '1.1.1', 'available' => ['1.1.1'], 'base' => ''],
        ], (new CatalogBuilder())->cores($coreList, '1.1.1'));
    }

    public function testWersjeDoWyboruZWydan(): void
    {
        $coreList = ['platforms' => [
            ['id' => 'esp32:esp32', 'installed_version' => '3.1.1', 'latest_version' => '3.3.12', 'releases' => ['3.1.1' => ['name' => 'esp32']]],
        ]];
        $releases = ['esp32:esp32' => ['3.0.6', '3.0.7', '3.1.0', '3.1.1', '3.2.0', '3.3.12', '3.3.0-RC1']];

        $cores = (new CatalogBuilder())->cores($coreList, '1.1.1', $releases, ['v1.0.4', 'v1.1.0', 'v1.1.1', 'v1.5.1']);

        self::assertSame(['3.0.7', '3.1.0', '3.1.1', '3.2.0', '3.3.12'], $cores['esp32']['available']);
        self::assertSame('3.3.12', $cores['esp32']['latest']);
        self::assertSame(['1.0.4', '1.1.0', '1.1.1', '1.5.1'], $cores['arduino']['available']);
        self::assertSame('1.5.1', $cores['arduino']['latest']);
    }

    public function testSzczegolyPlytkiBezPelnejListyWlasciwosci(): void
    {
        $details = (new CatalogBuilder())->boardDetails([
            'fqbn' => 'esp32:esp32:esp32c5',
            'name' => 'ESP32C5 Dev Module',
            'config_options' => [['option' => 'PartitionScheme']],
            'build_properties' => ['build.board=ESP32C5_DEV', 'build.mcu=esp32c5', 'build.bootloader_addr=0x2000', 'zepsuta'],
        ]);

        self::assertArrayNotHasKey('build_properties', $details);
        self::assertSame('esp32c5', $details['mcu']);
        self::assertSame('0x2000', $details['bootloader_addr']);
        self::assertSame([['option' => 'PartitionScheme']], $details['config_options']);
    }

    public function testTabelePartycjiSchematow(): void
    {
        $output = <<<'CSV'
            == min_spiffs
            # Name,   Type, SubType, Offset,  Size, Flags
            nvs,      data, nvs,     0x9000,  0x5000,
            otadata,  data, ota,     0xe000,  0x2000,
            app0,     app,  ota_0,   0x10000, 0x1E0000,
            app1,     app,  ota_1,   0x1F0000,0x1E0000,
            coredump, data, coredump,0x3F0000,0x10000,
            == zigbee_zczr_8MB
            spiffs,     data, spiffs,  0x690000,0x15A000,
            coredump,   data, coredump,0x7F0000,0x10000,
            == minimal
            nvs,      data, nvs,     36K,     20K,
            factory,  app,  factory, 64K,     1900K,
            == pusta
            # bez partycji
            CSV;

        $partitions = (new CatalogBuilder())->partitions($output);
        self::assertSame(['min_spiffs', 'zigbee_zczr_8MB', 'minimal'], array_keys($partitions));
        self::assertSame(['flash' => 4, 'ota' => true, 'app' => 0x1E0000], array_slice($partitions['min_spiffs'], 0, 3));
        self::assertSame(['flash' => 8, 'ota' => false, 'app' => 0], array_slice($partitions['zigbee_zczr_8MB'], 0, 3));
        self::assertSame(['flash' => 2, 'ota' => false, 'app' => 1900 * 1024], array_slice($partitions['minimal'], 0, 3));
        self::assertSame(PartitionTable::fromCsv("nvs, data, nvs, 36K, 20K,\nfactory, app, factory, 64K, 1900K,\n")?->layout, $partitions['minimal']['layout']);
    }
}
