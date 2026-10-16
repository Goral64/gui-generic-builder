<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Service\ErrorSignatureService;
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

    public function testInnyBladMaInnaSygnature(): void
    {
        $service = new ErrorSignatureService();
        $inny = str_replace('#error TEST', '#error INNY', self::log('', '0c0a011ae375c324567f0ddaeb5a1fb0', ''));

        self::assertNotSame(
            $service->computeSignature(self::log('', '0c0a011ae375c324567f0ddaeb5a1fb0', '')),
            $service->computeSignature($inny),
        );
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
