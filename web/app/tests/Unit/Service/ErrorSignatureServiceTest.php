<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Service\ErrorSignatureService;
use App\Firmware\PartitionTable;
use PHPUnit\Framework\TestCase;

final class ErrorSignatureServiceTest extends TestCase
{
    public function testTenSamBladWRoznychZamowieniachMaTeSamaSygnature(): void
    {
        $service = new ErrorSignatureService();

        self::assertSame(
            $service->computeSignature(self::log('', '0c0a011ae375c324567f0ddaeb5a1fb0', '-DSUPLA_DS18B20')),
            $service->computeSignature(self::log('', '43a327edc7821d52450a95d7833c04ca', '-DSUPLA_BME280 -DSUPLA_OTA')),
        );
    }

    public function testKatalogTrybuTestowegoJestNormalizowany(): void
    {
        $service = new ErrorSignatureService();

        self::assertSame(
            $service->computeSignature(self::log('test_', '0c0a011ae375c324567f0ddaeb5a1fb0', '')),
            $service->computeSignature(self::log('test_', '43a327edc7821d52450a95d7833c04ca', '')),
        );
    }

    public function testDoMailaTrafiaCalyLog(): void
    {
        $log = self::log('', '0c0a011ae375c324567f0ddaeb5a1fb0', '') . str_repeat("\nnote: kolejna linia kompilatora", 200);

        self::assertGreaterThan(3000, strlen($log));
        self::assertSame(trim($log), (new ErrorSignatureService())->excerpt($log));
    }

    public function testLogPonadLimitKolumnyNiePrzecinaZnakuUtf8(): void
    {
        $excerpt = (new ErrorSignatureService())->excerpt(str_repeat('ąę', 40000));

        self::assertLessThanOrEqual(65535, strlen($excerpt));
        self::assertTrue(mb_check_encoding($excerpt, 'UTF-8'));
    }

    public function testObrazWiekszyNizPartycjaMaJednaSygnatureNiezaleznieOdRozmiarow(): void
    {
        $service = new ErrorSignatureService();
        $log = static fn(int $sketch, int $image): string => "Sketch uses {$sketch} bytes (99%) of program storage space.\n"
            . PartitionTable::IMAGE_TOO_LARGE . " {$image} > 1966080\nxxxxxxxxxxxxxxxxxx\nOPTIONS -DSUPLA_SUPLAN";

        self::assertSame($service->computeSignature($log(1950486, 2028096)), $service->computeSignature($log(1960000, 1990000)));
    }

    public function testInnyBladMaInnaSygnature(): void
    {
        $service = new ErrorSignatureService();
        $inny = str_replace('#error TEST', '#error INNY', self::log('', '0c0a011ae375c324567f0ddaeb5a1fb0', ''));

        self::assertNotSame(
            $service->computeSignature(self::log('', '0c0a011ae375c324567f0ddaeb5a1fb0', '')),
            $service->computeSignature($inny),
        );
    }

    public function testPlatformioTenSamBladWRoznychZamowieniachMaTeSamaSygnature(): void
    {
        $service = new ErrorSignatureService();

        self::assertSame(
            $service->computeSignature(self::pioLog('fork-test_', '0c0a011ae375c324567f0ddaeb5a1fb0', '-DSUPLA_RELAY', 'OneWire', '96.66')),
            $service->computeSignature(self::pioLog('fork-test_', '43a327edc7821d52450a95d7833c04ca', '-DSUPLA_BME280', 'Adafruit_BME280', '12.03')),
        );
    }

    public function testPlatformioInnyBladMaInnaSygnature(): void
    {
        $service = new ErrorSignatureService();
        $log = self::pioLog('', '0c0a011ae375c324567f0ddaeb5a1fb0', '', 'OneWire', '1.0');

        self::assertNotSame($service->computeSignature($log), $service->computeSignature(str_replace('Unknown UI_LANGUAGE', 'Inny błąd', $log)));
    }

    public function testKatalogTrybuForkTestJestNormalizowany(): void
    {
        $service = new ErrorSignatureService();

        self::assertSame(
            $service->computeSignature(self::log('fork-test_', '0c0a011ae375c324567f0ddaeb5a1fb0', '')),
            $service->computeSignature(self::log('fork-test_', '43a327edc7821d52450a95d7833c04ca', '')),
        );
    }

    /**
     * Log kompilacji PlatformIO (PioBuildScript): sekcja [env:ggb] z ggb_env.py, wyjście pio run, parametry.
     */
    private static function pioLog(string $mode, string $hash, string $options, string $library, string $seconds): string
    {
        $project = "/app_data/code/pio_{$mode}bv26.10.03-26.10.23_gvNX26.10.23.5_en_{$hash}";

        return <<<LOG
            [env:ggb]
            extends = env:GUI-Generic-NX-ESP32
            lib_deps =
            board_build.partitions = min_spiffs.csv
            build_flags =
                -DCORE_DEBUG_LEVEL=0
                {$options}
                -D OPTIONS_HASH='"{$hash}"'
            Processing ggb (board: esp32dev; platform: espressif32; framework: arduino)
            --------------------------------------------------------------------------------
            Tool Manager: Installing https://github.com/pioarduino/registry/releases/download/0.0.1/esptoolpy-v5.4.0.zip
            Unpacking 0% 10% 20%
            Settings pages: supla-device-settings-pages.patch already applied
            Dependency Graph
            |-- SuplaDevice @ 26.8
            |-- {$library} @ 1.0
            |   |-- Wire @ 3.3.12
            Building in release mode
            Compiling .pio/build/ggb/lib217/{$library}/{$library}.cpp.o
            Archiving .pio/build/ggb/lib217/lib{$library}.a
            Indexing .pio/build/ggb/lib217/lib{$library}.a
            src/src/device/../language/language.h:18:2: error: #error "Unknown UI_LANGUAGE; use a bare code without quotes, e.g. -D UI_LANGUAGE=pl"
               18 | #error "Unknown UI_LANGUAGE; use a bare code without quotes, e.g. -D UI_LANGUAGE=pl"
                  |  ^~~~~
            In file included from {$project}/src/main.cpp:1:
            *** [.pio/build/ggb/src/src/device/device_config.cpp.o] Error 1
            ========================= [FAILED] Took {$seconds} seconds =========================
            Environment    Status    Duration
            -------------  --------  ------------
            ggb            FAILED    00:00:{$seconds}
            xxxxxxxxxxxxxxxxxx
            BOARD esp32:esp32:d32:PartitionScheme=min_spiffs
            BOARD_NAME ESP32
            OPTIONS {$options}
            LOG;
    }

    /**
     * Log w postaci zapisywanej od włączenia komunikatów kompilatora: wyjście kompilatora, wynik, parametry.
     */
    private static function log(string $mode, string $hash, string $options): string
    {
        $build = "GUI-Generic_{$mode}bv6.1_gv26.07.02a_pl_{$hash}";

        return <<<LOG
            {$build}/{$build}.ino:1102:2: error: #error TEST blad
             1102 | #error TEST blad
                  |  ^~~~~

            Used library          Version Path
            SuplaDevice           25.11   {$build}/libraries/SuplaDevice
            Error during build: exit status 1
            xxxxxxxxxxxxxxxxxx
            BOARD esp8266:esp8266:generic:eesz=1M64
            BOARD_NAME
            OPTIONS -DBUILDER_TEST {$options}
            LOG;
    }
}
