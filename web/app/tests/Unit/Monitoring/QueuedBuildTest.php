<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\QueuedBuild;
use PHPUnit\Framework\TestCase;

final class QueuedBuildTest extends TestCase
{
    public function testOczekujaceZlecenie(): void
    {
        $item = QueuedBuild::fromFile('/app_data/bv6.1_gv26.07.02a_pl_34930f705638b645ae62e489e1d0912f.sh', 1700000000);

        self::assertNotNull($item);
        self::assertSame(QueuedBuild::STATE_WAITING, $item->state);
        self::assertSame('34930f705638b645ae62e489e1d0912f', $item->hash);
        self::assertSame('6.1', $item->builderVer);
        self::assertSame('26.07.02a', $item->guiVer);
        self::assertSame('pl', $item->lang);
        self::assertSame(1700000000, $item->queuedAt);
    }

    public function testTrwajacaKompilacja(): void
    {
        $item = QueuedBuild::fromFile('/app_data/bv6.1_gv26.07.02a_de_abcdef1234567890abcdef1234567890.sh.run', 1);

        self::assertNotNull($item);
        self::assertSame(QueuedBuild::STATE_RUNNING, $item->state);
        self::assertSame('de', $item->lang);
    }

    public function testZlecenieTestowe(): void
    {
        $item = QueuedBuild::fromFile('/app_data/bv26.03_gv26.09.01_en_abcdef1234567890abcdef1234567890.sh.test', 1);

        self::assertNotNull($item);
        self::assertSame(QueuedBuild::STATE_TEST, $item->state);
        self::assertSame('26.03', $item->builderVer);
        self::assertSame('26.09.01', $item->guiVer);
    }

    public function testZlecenieTrybuZPrzedrostkiem(): void
    {
        $item = QueuedBuild::fromFile('/app_data/fork-test_bv26.10.03-26.10.18_gvNEW26.10.19.1_en_15de976391cbdf26267cbfafa85770e7.sh.run', 1);

        self::assertNotNull($item);
        self::assertSame(QueuedBuild::STATE_RUNNING, $item->state);
        self::assertSame('15de976391cbdf26267cbfafa85770e7', $item->hash);
        self::assertSame('26.10.03-26.10.18', $item->builderVer);
        self::assertSame('NEW26.10.19.1', $item->guiVer);
        self::assertSame('en', $item->lang);
    }

    public function testPlikiSpozaKolejkiSaPomijane(): void
    {
        self::assertNull(QueuedBuild::fromFile('/app_data/guiVer-rm.sh', 1), 'skrypt aktualizacji nie jest zleceniem');
        self::assertNull(QueuedBuild::fromFile('/app_data/bv6.1_gv26.07_pl_hash.txt', 1));
        self::assertNull(QueuedBuild::fromFile('/app_data/cores.json', 1));
    }

    public function testTablicaDlaWidoku(): void
    {
        $item = QueuedBuild::fromFile('/app_data/bv6.1_gv26.07.02a_pl_34930f705638b645ae62e489e1d0912f.sh', 5);

        self::assertNotNull($item);
        self::assertSame(
            ['state' => 'waiting', 'hash' => '34930f705638b645ae62e489e1d0912f', 'builderVer' => '6.1', 'guiVer' => '26.07.02a', 'lang' => 'pl', 'queuedAt' => 5],
            $item->toArray(),
        );
    }
}
