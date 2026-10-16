<?php

declare(strict_types=1);

namespace Tests\Unit\Sources;

use App\Sources\SyncReport;
use App\Sources\SyncResult;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class SyncReportTest extends TestCase
{
    public function testSuccessfulReport(): void
    {
        $report = new SyncReport([new SyncResult('gg', true, 'zaktualizowano')], 'deploy', new DateTimeImmutable('2026-09-18 12:00:00'));

        self::assertTrue($report->isSuccessful());
        self::assertSame([], $report->failures());
        self::assertSame('OK   gg: zaktualizowano', $report->summary());
    }

    public function testReportWithFailure(): void
    {
        $report = new SyncReport([
            new SyncResult('gg', true, 'zaktualizowano'),
            new SyncResult('gg-test', false, 'git fetch: błąd'),
        ], 'panel', new DateTimeImmutable('2026-09-18 12:00:00'));

        self::assertFalse($report->isSuccessful());
        self::assertCount(1, $report->failures());
        self::assertSame([
            'finished_at' => '2026-09-18 12:00:00',
            'actor' => 'panel',
            'ok' => false,
            'results' => [
                ['name' => 'gg', 'ok' => true, 'message' => 'zaktualizowano'],
                ['name' => 'gg-test', 'ok' => false, 'message' => 'git fetch: błąd'],
            ],
        ], $report->toArray());
    }
}
