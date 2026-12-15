<?php

declare(strict_types=1);

namespace Tests\Unit\Platformio;

use App\Platformio\PioBuildScript;
use App\Platformio\PioEnvironments;
use App\Scheduler\CompileLimit;
use PHPUnit\Framework\TestCase;

final class PioBuildScriptTest extends TestCase
{
    private const INI = "[env]\nextra_scripts = pre:scripts/patch_supla_device.py\n\n[env:GUI-Generic-NX-ESP8266]\nboard = esp8285\n\n"
        . "[env:GUI-Generic-NX-ESP32]\nboard = esp32dev\n\n[env:GUI-Generic-NX-ESP32C6-ZIGBEE-4MB]\nboard = esp32-c6-devkitc-1\n"
        . "; [env:GUI-Generic-NX-ESP32S3]\n";

    public function testSrodowiskoDlaUkladu(): void
    {
        self::assertSame('GUI-Generic-NX-ESP32', PioEnvironments::forSoc('esp32', self::INI));
        self::assertSame('GUI-Generic-NX-ESP8266', PioEnvironments::forSoc('esp8285', self::INI));
        self::assertSame('GUI-Generic-NX-ESP32C6-ZIGBEE-4MB', PioEnvironments::forSoc('esp32c6', self::INI));
    }

    public function testBrakSrodowiskaWZrodlach(): void
    {
        self::assertNull(PioEnvironments::forSoc('esp32s3', self::INI), 'zakomentowana sekcja to brak środowiska');
        self::assertNull(PioEnvironments::forSoc('esp32h2', self::INI), 'układ spoza listy');
    }

    public function testLiczbaProcesowKompilatora(): void
    {
        self::assertStringContainsString('pio run -e ggb; }', $this->script()->render(), 'bez JOBS — domyślna PlatformIO');
        self::assertStringContainsString("JOBS=2\n{ ", $this->script(jobs: CompileLimit::jobsShell(2, '/app_data'))->render());
        $auto = $this->script(jobs: CompileLimit::jobsShell(0, '/app_data'))->render();
        self::assertStringContainsString('RUNNING=$(ls -1 /app_data/*bv*.sh.run', $auto);
        self::assertStringContainsString('pio run -e ggb -j ${JOBS}; }', $auto);
    }

    public function testSkladniaBash(): void
    {
        foreach ([true, false] as $testMode) {
            foreach (['', '{"NAME":"Test","GPIO":[0,1]}'] as $json) {
                $file = tempnam(sys_get_temp_dir(), 'pio');
                file_put_contents($file, $this->script(testMode: $testMode, jsonDefinition: $json)->render());
                exec('bash -n ' . escapeshellarg($file) . ' 2>&1', $output, $code);
                unlink($file);
                self::assertSame(0, $code, implode("\n", $output));
            }
        }
    }

    public function testNaglowekIPlytkaDlaManifestu(): void
    {
        $lines = explode("\n", $this->script()->render());

        self::assertSame('#!/bin/bash', $lines[0]);
        self::assertSame(PioBuildScript::ENGINE_LINE, $lines[1], 'kolejka rozpoznaje silnik po drugim wierszu');
        // Ten sam wzorzec co Build::getManifest() i Build::esp32Fqbn()
        self::assertSame(1, preg_match('/-b ([a-z0-9_]+:[a-z0-9_]+:[a-z0-9_]+)/i', implode("\n", $lines), $match));
        self::assertSame('esp32:esp32:d32', $match[1]);
        self::assertContains('ZRODLA_COMMIT=0123456789abcdef0123456789abcdef01234567', $lines, 'kolejka czyta commit zamówienia');
    }

    public function testWywolaniePomocnika(): void
    {
        $script = $this->script(host: 'builder.example', partitions: 'partitions/zigbee_zczr_4mb.csv')->render();

        self::assertStringContainsString("python3 /ggb/ggb_env.py --project '/app_data/code/pio_bv_hash'", $script);
        self::assertStringContainsString("--env 'GUI-Generic-NX-ESP32'", $script);
        self::assertStringContainsString("--fqbn 'esp32:esp32:d32:PartitionScheme=min_spiffs'", $script);
        // Flagi z cudzysłowami przechodzą jako jeden argument
        self::assertStringContainsString("--flags='-DSUPLA_RELAY '\\''-DUI_LANGUAGE=\"en\"'\\'''", $script);
        self::assertStringContainsString("--host 'builder.example'", $script);
        self::assertStringContainsString("--partitions 'partitions/zigbee_zczr_4mb.csv'", $script);
        self::assertStringNotContainsString('--sdk', $script);
        self::assertStringContainsString("--sdk '/app_data/sdk'", $this->script(sdkRoot: '/app_data/sdk')->render(), 'warianty bibliotek ESP-IDF (custom_sdkconfig)');
        self::assertStringContainsString('&& pio run -e ggb; } > status.log 2>error.log', $script);
        self::assertStringNotContainsString('--host', $this->script()->render());
    }

    public function testPlikiWynikowe(): void
    {
        $script = $this->script()->render();

        foreach (['GUI-Generic.ino.bin', 'partitions.bin', 'bootloader.bin', 'boot_app0.bin', 'GUI-Generic.merged.bin'] as $file) {
            self::assertStringContainsString('/app_data/bv/gv/en/hash/' . $file, $script);
        }
        self::assertStringContainsString('firmware.factory.bin', $script);
        self::assertStringContainsString('echo "GUID: 0123abcd-0000-0000-0000-000000000000" > status.log', $script);
        self::assertStringContainsString('mv /app_data/bv_gv_en_hash.sh.run /app_data/bv/gv/en/hash/cmd.sh', $script);
        self::assertStringContainsString('chmod -R 777 /app_data/bv/gv', $script);
    }

    public function testRozmiarPamieciDlaReadmePaczkiEsp32(): void
    {
        // Ten sam wzorzec co Build::esp32Readme()
        self::assertSame(1, preg_match('/merge_bin .*?--flash_size (\d+)MB (0x[0-9a-f]+) /i', $this->script(flashSize: '8MB', bootloaderOffset: '0x0')->render(), $match));
        self::assertSame(['8', '0x0'], [$match[1], $match[2]]);
        self::assertStringNotContainsString('merge_bin', $this->script()->render(), 'ESP8266 — bez obrazu scalonego');
    }

    public function testTrybTestowyUsuwaPoprzedniaWersje(): void
    {
        self::assertStringContainsString("\nrm -rf /app_data/bv/gv/en/hash\n", $this->script(testMode: true)->render());
        self::assertStringNotContainsString("\nrm -rf /app_data/bv/gv/en/hash\n", $this->script()->render());
    }

    public function testNazwaPlytkiZNawiasamiNiePsujeSkladni(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'pio');
        file_put_contents($file, $this->script(
            jsonDefinition: '{"NAME":"Sonoff Dual R3 (v2) $(touch /tmp/x) it\'s","GPIO":[0,1]}',
            boardName: 'Sonoff Dual R3 (v2)',
        )->render());
        exec('bash -n ' . escapeshellarg($file) . ' 2>&1', $output, $code);
        unlink($file);
        self::assertSame(0, $code, implode("\n", $output));
    }

    public function testDefinicjaJson(): void
    {
        self::assertStringContainsString("echo '{\"NAME\":\"Test\"}' >> status.log", $this->script(jsonDefinition: '{"NAME":"Test"}')->render());
        self::assertStringNotContainsString('JSON definition:', $this->script()->render());
    }

    private function script(
        bool $testMode = false,
        string $jsonDefinition = '',
        string $host = '',
        string $partitions = '',
        string $flashSize = '',
        string $bootloaderOffset = '',
        string $jobs = '',
        string $boardName = 'ESP32',
        string $sdkRoot = '',
    ): PioBuildScript {
        return new PioBuildScript(
            script: '/app_data/bv_gv_en_hash.sh',
            output: '/app_data/bv/gv/en/hash',
            project: '/app_data/code/pio_bv_hash',
            snapshot: '/app_data/code/zrodla_bv_hash',
            sourceDir: '/app_data/github/gg',
            commit: '0123456789abcdef0123456789abcdef01234567',
            testMode: $testMode,
            environment: 'GUI-Generic-NX-ESP32',
            fqbn: 'esp32:esp32:d32:PartitionScheme=min_spiffs',
            partitions: $partitions,
            flags: "-DSUPLA_RELAY '-DUI_LANGUAGE=\"en\"'",
            version: 'NX26.10.24',
            optionsHash: 'hash',
            builderHost: $host,
            board: 'esp32:esp32:d32:PartitionScheme=min_spiffs',
            boardName: $boardName,
            jsonBoard: '',
            jsonDefinition: $jsonDefinition,
            guid: '0123abcd-0000-0000-0000-000000000000',
            flashSize: $flashSize,
            bootloaderOffset: $bootloaderOffset,
            jobs: $jobs,
            sdkRoot: $sdkRoot,
        );
    }
}
