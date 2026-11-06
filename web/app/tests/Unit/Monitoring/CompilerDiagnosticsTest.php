<?php

namespace App\Tests\Unit\Monitoring;

use App\Monitoring\CompilerDiagnostics;
use PHPUnit\Framework\TestCase;

final class CompilerDiagnosticsTest extends TestCase
{
    private const PS = <<<'PS'
              1       0 Ss     7200     4 tail            tail -f /dev/null
             50       1 Z      3600     0 cc1plus         [cc1plus] <defunct>
             51       1 Z      1800     0 cc1plus         [cc1plus] <defunct>
             60       0 Ss      300     3 timeout         timeout -k 60 3600 bash -c /app_data/x_bv26_abc.sh.run
             61      60 S       300     3 bash            bash -c /app_data/x_bv26_abc.sh.run
             70      61 R        10 200000 cc1plus        /root/.arduino15/cc1plus -quiet main.cpp
             90       0 Rs        0     2 ps              ps -ww -eo pid=,ppid=,stat=,etimes=,rss=,comm=,args=
        PS;

    public function testListaBezWierszaPsOdNajstarszych(): void
    {
        $rows = CompilerDiagnostics::parsePs(self::PS);

        self::assertCount(6, $rows);
        self::assertSame(1, $rows[0]['pid']);
        self::assertSame('[cc1plus] <defunct>', $rows[1]['args']);
        self::assertSame(70, $rows[5]['pid']);
    }

    public function testGrupyIOsierocone(): void
    {
        $summary = CompilerDiagnostics::summary(CompilerDiagnostics::parsePs(self::PS));

        self::assertSame(['comm' => 'cc1plus', 'zombie' => true, 'count' => 2, 'orphans' => 2, 'oldest' => 3600, 'rssKb' => 0], $summary[0]);
        self::assertCount(5, $summary, 'działający cc1plus osobno od zombie');
    }

    public function testLiczniki(): void
    {
        self::assertSame(
            ['jobs' => 1, 'cc1plus' => 1, 'zombies' => 2, 'procs' => 6],
            CompilerDiagnostics::counts(CompilerDiagnostics::parsePs(self::PS)),
        );
    }
}
