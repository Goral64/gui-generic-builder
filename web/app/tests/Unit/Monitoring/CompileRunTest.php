<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Entity\CompileRun;
use PHPUnit\Framework\TestCase;

final class CompileRunTest extends TestCase
{
    public function testNowyPrzebiegJestWToku(): void
    {
        $run = new CompileRun('abc123');

        self::assertSame('abc123', $run->getHash());
        self::assertTrue($run->isRunning());
        self::assertSame(CompileRun::RESULT_RUNNING, $run->getResult());
        self::assertNull($run->getFinishedAt());
        self::assertNull($run->getDurationSeconds());
    }

    public function testZamkniecieLiczyCzasTrwaniaIZapisujeWynik(): void
    {
        $run = new CompileRun('abc123');
        $run->finish(CompileRun::RESULT_OK);

        self::assertFalse($run->isRunning());
        self::assertSame(CompileRun::RESULT_OK, $run->getResult());
        self::assertNotNull($run->getFinishedAt());
        self::assertGreaterThanOrEqual(0, (int) $run->getDurationSeconds());
        self::assertNull($run->getErrorSignature(), 'udana kompilacja nie ma sygnatury błędu');
    }

    public function testZamkniecieBledemZapisujeSygnature(): void
    {
        $run = (new CompileRun('abc123'))->finish(CompileRun::RESULT_ERROR, 'd41d8cd98f00b204e9800998ecf8427e');

        self::assertSame(CompileRun::RESULT_ERROR, $run->getResult());
        self::assertSame('d41d8cd98f00b204e9800998ecf8427e', $run->getErrorSignature());
    }

    public function testOpisPrzepisujeDaneKompilacji(): void
    {
        $run = (new CompileRun('abc123'))->describe('6.1', '26.07.02a', '25.11', 'pl', 'main', 'esp8266:esp8266:generic', 'Generic ESP8266');

        self::assertSame('6.1', $run->getBuilderVer());
        self::assertSame('26.07.02a', $run->getGuiVer());
        self::assertSame('25.11', $run->getSuplaDeviceVer());
        self::assertSame('pl', $run->getLang());
        self::assertSame('main', $run->getMode());
        self::assertSame('esp8266:esp8266:generic', $run->getBoard());
        self::assertSame('Generic ESP8266', $run->getBoardModel());
    }
}
