<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\DeviceAccessProbe;
use App\Monitoring\DeviceRequestLog;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class DeviceRequestLogTest extends TestCase
{
    private const HASH = 'ab1440e7ab1440e7ab1440e7ab1440e7';

    private Connection $connection;

    private DeviceRequestLog $log;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement(
            'CREATE TABLE device_request_failures (id INTEGER PRIMARY KEY AUTOINCREMENT, hash VARCHAR(32), gui_ver VARCHAR(40),'
            . ' result VARCHAR(10), attempts INT, first_at DATETIME, last_at DATETIME, UNIQUE (hash, gui_ver, result))',
        );
        $this->log = new DeviceRequestLog($this->connection, new NullLogger());
    }

    public function testPowtorzeniaZwiekszajaLicznik(): void
    {
        $this->log->record(self::HASH, 'NX26.12.14.1', 'UNKNOWN');
        $this->log->record(self::HASH, 'NX26.12.14.1', 'UNKNOWN');
        $this->log->record(self::HASH, 'NX26.12.14.1', 'ERROR');

        self::assertEquals(['UNKNOWN' => 2, 'ERROR' => 1], $this->connection->fetchAllKeyValue('SELECT result, attempts FROM device_request_failures'));
    }

    public function testUdaneOdpowiedziIWlasneSprawdzenieSaPomijane(): void
    {
        foreach (['NONE', 'WAIT', 'READY'] as $status) {
            $this->log->record(self::HASH, 'NX26.12.14.1', $status);
        }
        $this->log->record(DeviceAccessProbe::HASH, 'test', 'UNKNOWN');

        self::assertSame(0, $this->rows());
    }

    public function testWersjaZAdresuJestPrzycinana(): void
    {
        $this->log->record(self::HASH, "NX\xff" . str_repeat('a', 100), 'UNKNOWN');

        self::assertSame('NX?' . str_repeat('a', 37), $this->connection->fetchOne('SELECT gui_ver FROM device_request_failures'));
    }

    public function testPelnaTabelaNiePrzyjmujeNowychWierszy(): void
    {
        $this->log->record(self::HASH, 'NX1', 'UNKNOWN');
        $this->connection->executeStatement(
            'WITH RECURSIVE n(i) AS (SELECT 2 UNION ALL SELECT i + 1 FROM n WHERE i < ' . DeviceRequestLog::MAX_ROWS . ')'
            . " INSERT INTO device_request_failures (hash, gui_ver, result, attempts) SELECT 'x' || i, '', 'UNKNOWN', 1 FROM n",
        );
        $this->log->record(self::HASH, 'NX2', 'UNKNOWN');
        $this->log->record(self::HASH, 'NX1', 'UNKNOWN');

        self::assertSame(DeviceRequestLog::MAX_ROWS, $this->rows());
        self::assertEquals(2, $this->connection->fetchOne("SELECT attempts FROM device_request_failures WHERE gui_ver = 'NX1'"));
    }

    public function testBladBazyNiePrzerywaOdpowiedzi(): void
    {
        $this->connection->executeStatement('DROP TABLE device_request_failures');
        $this->log->record(self::HASH, 'NX1', 'UNKNOWN');

        $this->expectNotToPerformAssertions();
    }

    private function rows(): int
    {
        $rows = $this->connection->fetchOne('SELECT COUNT(*) FROM device_request_failures');

        return is_numeric($rows) ? (int) $rows : -1;
    }
}
