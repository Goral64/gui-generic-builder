<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use App\Sources\SourceMode;
use arduino_cli\BoardCatalog;
use arduino_cli\BoardDeclarations;
use arduino_cli\PartitionDeclarations;
use App\Firmware\PartitionTable;
use PHPUnit\Framework\TestCase;

/**
 * Katalog płytek: lista formularza (deklaracje ∩ rdzenie ∩ ustawienia), nazwy, kolejność, beta, pamięci,
 * płytka domyślna, układ i adres bootloadera.
 */
final class BoardCatalogTest extends TestCase
{
    /**
     * @return array<string, array{id: string, details: array<mixed>}>
     */
    private function catalog(): array
    {
        $eesz = ['option' => 'eesz', 'values' => [
            ['value' => '1M64', 'value_label' => '1MB'], ['value' => '4M1M', 'value_label' => '4MB'], ['value' => '16M14M', 'value_label' => '16MB'],
        ]];
        $partition = ['option' => 'PartitionScheme', 'values' => [
            ['value' => 'min_spiffs', 'value_label' => 'Minimal SPIFFS'], ['value' => 'huge_app', 'value_label' => 'Huge APP'],
        ]];

        return [
            'ESP32C5 Dev Module' => ['id' => 'esp32:esp32:esp32c5', 'details' => ['mcu' => 'esp32c5', 'bootloader_addr' => '0x2000', 'config_options' => [$partition]]],
            'ESP32C6 Dev Module' => ['id' => 'esp32:esp32:esp32c6', 'details' => ['mcu' => 'esp32c6', 'bootloader_addr' => '0x0', 'config_options' => [$partition]]],
            'Generic ESP8266 Module' => ['id' => 'esp8266:esp8266:generic', 'details' => ['mcu' => 'esp8266', 'config_options' => [$eesz]]],
            'Generic ESP8285 Module' => ['id' => 'esp8266:esp8266:esp8285', 'details' => ['mcu' => 'esp8266', 'config_options' => [$eesz]]],
            'LOLIN D32' => ['id' => 'esp32:esp32:d32', 'details' => ['mcu' => 'esp32', 'bootloader_addr' => '0x1000', 'config_options' => [$partition]]],
        ];
    }

    public function testBezUstawienListaJakDotad(): void
    {
        $catalog = new BoardCatalog($this->catalog(), BoardDeclarations::LEGACY);

        // Tylko zadeklarowane (LEGACY bez C5) i obecne w rdzeniach; nazwy i kolejność jak przed katalogiem
        self::assertSame(
            ['ESP32C6 Dev Module (⚠️beta)', 'Generic ESP8266 Module', 'Generic ESP8285 Module', 'ESP32 Dev Module'],
            array_keys($catalog->formBoards()),
        );
        self::assertSame(['1MB' => 'eesz=1M64', '4MB' => 'eesz=4M1M'], $catalog->flashSizes('esp8266:esp8266:generic'));
        self::assertSame('esp8266:esp8266:generic', $catalog->defaultBoard());
        self::assertSame('eesz=1M64', $catalog->defaultFlashSize());
    }

    public function testUstawieniaPanelu(): void
    {
        $declared = ['esp8266' => 'esp8266:esp8266:generic', 'esp32' => 'esp32:esp32:d32', 'esp32c5' => 'esp32:esp32:esp32c5'];
        $catalog = new BoardCatalog($this->catalog(), $declared, [
            'boards' => [
                'esp32:esp32:esp32c5' => ['order' => 1, 'beta' => true, 'label' => 'ESP32-C5', 'flash' => ['PartitionScheme=huge_app']],
                'esp32:esp32:d32' => ['enabled' => false],
            ],
            'default' => ['fqbn' => 'esp32:esp32:esp32c5', 'flash' => 'PartitionScheme=min_spiffs'],
        ]);

        self::assertSame(['ESP32-C5 (⚠️beta)', 'Generic ESP8266 Module'], array_keys($catalog->formBoards()));
        self::assertFalse($catalog->isFormBoard('esp32:esp32:d32'));
        self::assertTrue($catalog->isKnown('esp32:esp32:d32:PartitionScheme=min_spiffs'), 'wyłączona płytka zostaje dla rekompilacji');
        self::assertSame(['Huge APP' => 'PartitionScheme=huge_app'], $catalog->flashSizes('esp32:esp32:esp32c5'));
        self::assertSame('esp32:esp32:esp32c5', $catalog->defaultBoard());
        // Zapisana pamięć domyślna niedozwolona dla płytki — pierwsza dozwolona
        self::assertSame('PartitionScheme=huge_app', $catalog->defaultFlashSize());
    }

    public function testSchematyZigbeeWPaneluTylkoDlaUkladowZRadiem(): void
    {
        $zigbee = ['option' => 'PartitionScheme', 'values' => [
            ['value' => 'min_spiffs', 'value_label' => 'Minimal SPIFFS'], ['value' => 'zigbee_zczr_8MB', 'value_label' => 'Zigbee ZCZR 8MB with spiffs'],
        ]];
        $catalog = $this->catalog();
        $catalog['ESP32C3 Dev Module'] = ['id' => 'esp32:esp32:esp32c3', 'details' => ['mcu' => 'esp32c3', 'config_options' => [$zigbee]]];
        $catalog['ESP32C5 Dev Module']['details']['config_options'] = [$zigbee];
        $catalog['ESP32C6 Dev Module']['details']['config_options'] = [$zigbee];
        $boards = new BoardCatalog($catalog, BoardDeclarations::LEGACY);

        self::assertSame(['Minimal SPIFFS' => 'PartitionScheme=min_spiffs'], $boards->allFlashSizes('esp32:esp32:esp32c3'));
        foreach (['esp32:esp32:esp32c5', 'esp32:esp32:esp32c6'] as $fqbn) {
            self::assertContains('PartitionScheme=zigbee_zczr_8MB', $boards->allFlashSizes($fqbn), $fqbn);
        }
    }

    public function testC5DomyslnieBeta(): void
    {
        $catalog = new BoardCatalog($this->catalog(), ['esp32c5' => 'esp32:esp32:esp32c5']);

        self::assertTrue($catalog->settings('esp32:esp32:esp32c5')['beta']);
        // Jawne ustawienie z panelu ma pierwszeństwo
        $saved = new BoardCatalog($this->catalog(), ['esp32c5' => 'esp32:esp32:esp32c5'], ['boards' => ['esp32:esp32:esp32c5' => ['beta' => false]]]);
        self::assertFalse($saved->settings('esp32:esp32:esp32c5')['beta']);
    }

    public function testDawnyWspolnyZapisObowiazujeKazdyTryb(): void
    {
        $legacy = ['boards' => ['esp32:esp32:d32' => ['enabled' => false]], 'default' => ['fqbn' => 'esp8266:esp8266:generic', 'flash' => 'eesz=1M64']];

        foreach (SourceMode::cases() as $mode) {
            self::assertSame($legacy, BoardCatalog::modeConfig($legacy, $mode));
        }
        self::assertSame([], BoardCatalog::modeConfig([], SourceMode::Fork));
    }

    public function testZapisTrybuNieRuszaPozostalych(): void
    {
        $legacy = ['boards' => ['esp32:esp32:d32' => ['enabled' => false]], 'default' => ['fqbn' => 'esp8266:esp8266:generic', 'flash' => 'eesz=1M64']];
        $fork = ['boards' => ['esp32:esp32:d32' => ['label' => 'ESP32 forka']], 'default' => ['fqbn' => 'esp32:esp32:d32', 'flash' => 'PartitionScheme=min_spiffs']];

        // Pierwszy zapis rozpisuje dawny wspólny zapis na wszystkie tryby
        $state = BoardCatalog::withModeConfig($legacy, SourceMode::Fork, $fork);
        self::assertSame($fork, BoardCatalog::modeConfig($state, SourceMode::Fork));
        self::assertSame($legacy, BoardCatalog::modeConfig($state, SourceMode::Main));
        self::assertSame($legacy, BoardCatalog::modeConfig($state, SourceMode::ForkTest));

        // Kolejny zapis innego trybu zostawia ustawienia forka
        $state = BoardCatalog::withModeConfig($state, SourceMode::Test, []);
        self::assertSame($fork, BoardCatalog::modeConfig($state, SourceMode::Fork));
        self::assertSame([], BoardCatalog::modeConfig($state, SourceMode::Test));
        self::assertSame($legacy, BoardCatalog::modeConfig($state, SourceMode::Main));
    }

    public function testFormularzeTrybowZRoznaKonfiguracja(): void
    {
        $state = BoardCatalog::withModeConfig([], SourceMode::Fork, ['boards' => ['esp32:esp32:d32' => ['enabled' => false]]]);
        $main = new BoardCatalog($this->catalog(), BoardDeclarations::LEGACY, BoardCatalog::modeConfig($state, SourceMode::Main));
        $fork = new BoardCatalog($this->catalog(), BoardDeclarations::LEGACY, BoardCatalog::modeConfig($state, SourceMode::Fork));

        self::assertTrue($main->isFormBoard('esp32:esp32:d32'));
        self::assertFalse($fork->isFormBoard('esp32:esp32:d32'));
        self::assertNull($main->savedSettings('esp32:esp32:d32'));
        self::assertSame(['enabled' => false], $fork->savedSettings('esp32:esp32:d32'));
    }

    public function testUkladIAdresBootloadera(): void
    {
        $catalog = new BoardCatalog($this->catalog(), ['esp8285' => 'esp8266:esp8266:esp8285', 'esp32c5' => 'esp32:esp32:esp32c5']);

        // ESP8285 ma w rdzeniu mcu=esp8266 — układ z deklaracji
        self::assertSame('esp8285', $catalog->soc('esp8266:esp8266:esp8285:eesz=1M64'));
        self::assertSame('esp32c5', $catalog->soc('ESP32-C5'));
        self::assertSame('esp32:esp32:esp32c5', $catalog->fqbnForSoc('esp32c5'));
        self::assertSame('0x2000', $catalog->bootloaderOffset('esp32:esp32:esp32c5:PartitionScheme=min_spiffs'));
        self::assertSame(4096, $catalog->bootloaderOffsetInt('esp32:esp32:d32'));
        self::assertSame('esp32c5', $catalog->mcu('esp32:esp32:esp32c5'));
        self::assertTrue($catalog->hasCpuFrequency('esp8266:esp8266:esp8285'));
        self::assertFalse($catalog->hasCpuFrequency('esp32:esp32:d32'));
        self::assertTrue(BoardCatalog::isRiscV('esp32c5'));
        self::assertFalse(BoardCatalog::isRiscV('esp32s3'));
    }

    public function testTabelaPartycjiSchematuIOpcjeMenu(): void
    {
        $catalog = $this->catalog();
        $catalog['ESP32C6 Dev Module'] = ['id' => 'esp32:esp32:esp32c6', 'details' => [
            'mcu' => 'esp32c6',
            'config_options' => [['option' => 'FlashSize', 'values' => [['value' => '4M'], ['value' => '8M']]]],
            'partitions' => ['min_spiffs' => ['flash' => 4, 'ota' => true, 'app' => 1966080], 'zigbee_zczr_8MB' => ['flash' => 8, 'ota' => true, 'app' => 3407872]],
        ]];
        $boards = new BoardCatalog($catalog, BoardDeclarations::LEGACY);

        self::assertSame(8, $boards->partition('esp32:esp32:esp32c6:PartitionScheme=zigbee_zczr_8MB')?->flashMb);
        self::assertSame(1966080, $boards->partition('esp32:esp32:esp32c6:PartitionScheme=min_spiffs')?->appSize);
        self::assertNull($boards->partition('esp32:esp32:esp32c6:PartitionScheme=huge_app'), 'schemat bez danych');
        self::assertNull($boards->partition('esp32:esp32:d32:PartitionScheme=min_spiffs'), 'katalog bez tabel');
        self::assertNull($boards->partition('esp8266:esp8266:generic:eesz=1M64'));
        self::assertTrue($boards->hasOption('esp32:esp32:esp32c6:PartitionScheme=min_spiffs', 'FlashSize', '8M'));
        self::assertFalse($boards->hasOption('esp32:esp32:esp32c6', 'FlashSize', '16M'));
        self::assertFalse($boards->hasOption('esp32:esp32:d32', 'FlashSize', '8M'));
    }

    public function testTabelePartycjiFirmwareNaLiscieUkladu(): void
    {
        $dir = sys_get_temp_dir() . '/ggb-partitions-' . uniqid();
        mkdir($dir);
        $minSpiffs = "nvs, data, nvs, 0x9000, 0x5000,\notadata, data, ota, 0xe000, 0x2000,\napp0, app, ota_0, 0x10000, 0x1E0000,\n"
            . "app1, app, ota_1, 0x1F0000, 0x1E0000,\nspiffs, data, spiffs, 0x3D0000, 0x20000,\ncoredump, data, coredump, 0x3F0000, 0x10000,\n";
        file_put_contents("{$dir}/zigbee_zczr_4mb.csv", "nvs, data, nvs, 0x9000, 0x5000,\napp0, app, factory, 0x10000, 0x3C0000,\n");
        file_put_contents("{$dir}/min_spiffs_4mb.csv", str_replace('0xe000', '0xE000', $minSpiffs));
        $partitions = PartitionDeclarations::fromConfig(['PARTITIONS' => [
            'zigbee_zczr_4mb' => ['name' => 'Zigbee 4MB bez OTA', 'soc' => ['only' => ['esp32c6']]],
            'min_spiffs_4mb' => ['name' => 'Kopia min_spiffs'],
            'brak_pliku' => ['name' => 'Bez pliku CSV'],
        ]]);
        $catalog = $this->catalog();
        $core = ['min_spiffs' => PartitionTable::fromCsv($minSpiffs)?->toArray()];
        foreach (['ESP32C6 Dev Module', 'LOLIN D32'] as $name) {
            $catalog[$name]['details']['partitions'] = $core;
        }
        $boards = new BoardCatalog($catalog, BoardDeclarations::LEGACY, ['boards' => [
            'esp32:esp32:esp32c6' => ['flash' => ['PartitionScheme=min_spiffs']],
        ]], $partitions, $dir);
        $withoutTables = new BoardCatalog($this->catalog(), BoardDeclarations::LEGACY, [], $partitions, $dir);

        try {
            self::assertSame(
                ['Minimal SPIFFS' => 'PartitionScheme=min_spiffs', 'Zigbee 4MB bez OTA' => 'Partitions=zigbee_zczr_4mb'],
                $boards->flashSizes('esp32:esp32:esp32c6'),
            );
            self::assertNotContains('Partitions=zigbee_zczr_4mb', $boards->flashSizes('esp32:esp32:d32'), 'tylko na C6');
            self::assertNotContains('Partitions=min_spiffs_4mb', $boards->flashSizes('esp32:esp32:d32'), 'identyczna ze schematem rdzenia');
            self::assertNotContains('Partitions=zigbee_zczr_4mb', $withoutTables->flashSizes('esp32:esp32:esp32c6'), 'katalog bez tabel rdzenia');
            $table = $boards->partition('esp32:esp32:esp32c6:Partitions=zigbee_zczr_4mb');
            self::assertNotNull($table);
            self::assertFalse($table->ota);
            self::assertSame(0x3C0000, $table->appSize);
        } finally {
            unlink("{$dir}/zigbee_zczr_4mb.csv");
            unlink("{$dir}/min_spiffs_4mb.csv");
            rmdir($dir);
        }
    }
}
