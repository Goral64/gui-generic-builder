<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use App\Firmware\PartitionTable;
use PHPUnit\Framework\TestCase;

final class PartitionTableTest extends TestCase
{
    public function testTabelaZOta(): void
    {
        $table = PartitionTable::fromCsv(<<<'CSV'
            # Name,   Type, SubType, Offset,  Size, Flags
            nvs,      data, nvs,     0x9000,  0x5000,
            otadata,  data, ota,     0xe000,  0x2000,
            app0,     app,  ota_0,   0x10000, 0x340000,
            app1,     app,  ota_1,   0x350000,0x340000,
            spiffs,   data, spiffs,  0x690000,0x15A000,
            coredump, data, coredump,0x7F0000,0x10000,
            CSV);

        self::assertNotNull($table);
        self::assertSame(8, $table->flashMb);
        self::assertTrue($table->ota);
        self::assertSame(0x340000, $table->appSize);
    }

    public function testTabelaBezOta(): void
    {
        // Tabela SuplaDeviceGUI dla Zigbee 4 MB: jedna aplikacja factory
        $table = PartitionTable::fromCsv(<<<'CSV'
            nvs,       data, nvs,     0x9000,   0x5000,
            app0,      app,  factory, 0x10000,  0x3C0000,
            spiffs,    data, spiffs,  0x3D0000, 0x20000,
            zb_storage,data, fat,     0x3F0000, 0x4000,
            zb_fct,    data, fat,     0x3F4000, 0x1000,
            CSV);

        self::assertNotNull($table);
        self::assertSame(4, $table->flashMb);
        self::assertFalse($table->ota);
        self::assertSame(0x3C0000, $table->appSize);
    }

    public function testSamoOtadataBezSlotuToNieOta(): void
    {
        $table = PartitionTable::fromCsv("otadata, data, ota, 0xe000, 0x2000,\nfactory, app, factory, 0x10000, 0x100000,\n");

        self::assertFalse($table?->ota);
        // „no_ota” rdzenia: otadata i jedna partycja ota_0 — nowa wersja nie ma dokąd trafić
        $single = PartitionTable::fromCsv("otadata, data, ota, 0xe000, 0x2000,\napp0, app, ota_0, 0x10000, 0x200000,\n");
        self::assertFalse($single?->ota);
        // factory + ota_0 — aktualizacja trafia do ota_0
        $factory = PartitionTable::fromCsv("otadata, data, ota, 0xe000, 0x2000,\nfactory, app, factory, 0x10000, 0x100000,\nota_0, app, ota_0, 0x110000, 0x100000,\n");
        self::assertTrue($factory?->ota);
    }

    public function testRozmiaryDziesietneIPusteAdresy(): void
    {
        $table = PartitionTable::fromCsv("nvs, data, nvs, , 1M,\nfactory, app, factory, , 1M,\n");

        self::assertSame(2, $table?->flashMb);
        self::assertSame(1024 * 1024, $table->appSize);
        self::assertNull(PartitionTable::fromCsv("# pusta\n"));
    }

    public function testZapisWKataloguPlytek(): void
    {
        $table = PartitionTable::fromArray(['flash' => 8, 'ota' => true, 'app' => 3407872, 'layout' => 'abc']);

        self::assertSame(['flash' => 8, 'ota' => true, 'app' => 3407872, 'layout' => 'abc'], $table?->toArray());
        self::assertSame('', PartitionTable::fromArray(['flash' => 8, 'ota' => true, 'app' => 3407872])?->layout, 'katalog bez odcisku');
        self::assertNull(PartitionTable::fromArray(8), 'dawny zapis samego rozmiaru');
    }

    public function testTaSamaTabelaRdzeniaIFirmware(): void
    {
        // min_spiffs.csv rdzenia i partitions/min_spiffs_4mb.csv SuplaDeviceGUI — inne wyrównanie i wielkość liter
        $core = PartitionTable::fromCsv(<<<'CSV'
            # Name,   Type, SubType, Offset,  Size, Flags
            nvs,      data, nvs,     0x9000,  0x5000,
            otadata,  data, ota,     0xe000,  0x2000,
            app0,     app,  ota_0,   0x10000, 0x1E0000,
            app1,     app,  ota_1,   0x1F0000,0x1E0000,
            spiffs,   data, spiffs,  0x3D0000,0x20000,
            coredump, data, coredump,0x3F0000,0x10000,
            CSV);
        $firmware = PartitionTable::fromCsv("nvs,data,nvs,0x9000,0x5000,\notadata,data,ota,0xE000,0x2000,\napp0,app,ota_0,0x10000,0x1E0000,\n"
            . "app1,app,ota_1,0x1F0000,0x1E0000,\nspiffs,data,spiffs,0x3D0000,0x20000,\ncoredump,data,coredump,0x3F0000,0x10000,\n");
        // Ten sam rozmiar pamięci, OTA i aplikacja, ale inny układ danych
        $other = PartitionTable::fromCsv("nvs,data,nvs,0x9000,0x5000,\notadata,data,ota,0xE000,0x2000,\napp0,app,ota_0,0x10000,0x1E0000,\n"
            . "app1,app,ota_1,0x1F0000,0x1E0000,\nspiffs,data,spiffs,0x3D0000,0x30000,\n");

        self::assertNotNull($core);
        self::assertNotNull($firmware);
        self::assertNotNull($other);
        self::assertTrue($core->sameAs($firmware));
        self::assertFalse($core->sameAs($other));
        $summary = PartitionTable::fromArray(['flash' => 4, 'ota' => true, 'app' => 0x1E0000]);
        self::assertTrue($summary?->sameAs($other), 'katalog bez odcisku — zgodne podsumowanie traktowane jak ta sama tabela');
    }

    public function testKontrolaRozmiaruObrazuWSkrypcieKompilacji(): void
    {
        $dir = sys_get_temp_dir() . '/ggb-image-size-' . getmypid();
        mkdir($dir);
        // Wpisy tabeli jak w partitions.bin: nvs, dwie partycje aplikacji (największa 0x1E0000), spiffs, znacznik MD5
        $entry = static fn(int $type, int $subtype, int $offset, int $size, string $name): string
            => pack('vCCVVa16V', 0x50AA, $type, $subtype, $offset, $size, $name, 0);
        file_put_contents($dir . '/partitions.bin', $entry(1, 2, 0x9000, 0x5000, 'nvs') . $entry(0, 0x10, 0x10000, 0x1E0000, 'app0')
            . $entry(0, 0x11, 0x1F0000, 0x100000, 'app1') . $entry(1, 0x82, 0x2F0000, 0x1E0000, 'spiffs')
            . str_repeat("\xEB", 32) . str_repeat("\xFF", 64));
        file_put_contents($dir . '/check.sh', "EXIT_CODE=0\n" . PartitionTable::imageSizeCheck('image.bin', 'partitions.bin') . "\necho \$EXIT_CODE\n");

        try {
            foreach ([0x1E0000 => '0', 0x1E0001 => '1'] as $size => $exitCode) {
                file_put_contents($dir . '/image.bin', str_repeat("\0", $size));
                @unlink($dir . '/error.log');
                $result = (string) shell_exec('cd ' . escapeshellarg($dir) . ' && bash check.sh');
                self::assertSame($exitCode, trim($result), "obraz {$size} B");
                $log = is_file($dir . '/error.log') ? (string) file_get_contents($dir . '/error.log') : '';
                self::assertSame($exitCode === '1' ? ['image' => $size, 'partition' => 0x1E0000] : null, PartitionTable::imageTooLarge($log));
            }
        } finally {
            array_map('unlink', glob($dir . '/*') ?: []);
            rmdir($dir);
        }
    }
}
