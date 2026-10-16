<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\CompileQueue;
use App\Monitoring\QueuedBuild;
use PHPUnit\Framework\TestCase;

final class CompileQueueTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-queue-test-' . uniqid();
        mkdir($this->dir, 0o750, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testPustaKolejka(): void
    {
        $queue = new CompileQueue($this->dir);

        self::assertSame([], $queue->items());
        self::assertSame(['running' => 0, 'waiting' => 0, 'test' => 0], $queue->counts());
    }

    public function testKolejnoscWToku_Oczekujace_Testowe(): void
    {
        $this->plik('bv6.1_gv26.07_pl_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.sh.test', 100);
        $this->plik('bv6.1_gv26.07_pl_bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.sh', 200);
        $this->plik('bv6.1_gv26.07_pl_cccccccccccccccccccccccccccccccc.sh.run', 300);

        $states = array_map(static fn(QueuedBuild $item): string => $item->state, (new CompileQueue($this->dir))->items());

        self::assertSame([QueuedBuild::STATE_RUNNING, QueuedBuild::STATE_WAITING, QueuedBuild::STATE_TEST], $states);
    }

    public function testWRamachStanuDecydujeCzasZlecenia(): void
    {
        // Drugi argument to wiek pliku w sekundach — większy = zlecenie starsze
        $this->plik('bv6.1_gv26.07_pl_bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.sh', 500);
        $this->plik('bv6.1_gv26.07_pl_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.sh', 100);

        $hashes = array_map(static fn(QueuedBuild $item): string => $item->hash, (new CompileQueue($this->dir))->items());

        self::assertSame(
            ['bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'],
            $hashes,
            'zlecenie czekające dłużej jest pierwsze w kolejce',
        );
    }

    public function testLiczbyWedlugStanu(): void
    {
        $this->plik('bv6.1_gv26.07_pl_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.sh', 1);
        $this->plik('bv6.1_gv26.07_de_bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.sh', 2);
        $this->plik('bv6.1_gv26.07_en_cccccccccccccccccccccccccccccccc.sh.run', 3);
        $this->plik('guiVer-rm.sh', 4);
        $this->plik('cores.json', 5);

        self::assertSame(['running' => 1, 'waiting' => 2, 'test' => 0], (new CompileQueue($this->dir))->counts());
    }

    public function testStanZleceniaDlaWersji(): void
    {
        $queue = new CompileQueue($this->dir);
        $wersja = 'bv6.1/gv26.07/pl/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

        self::assertNull($queue->stateForPath($wersja), 'bez pliku zlecenia — wersja nie jest w kolejce');

        $this->plik('bv6.1_gv26.07_pl_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.sh', 1);
        self::assertSame(QueuedBuild::STATE_WAITING, $queue->stateForPath($wersja));

        rename($this->dir . '/bv6.1_gv26.07_pl_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.sh', $this->dir . '/bv6.1_gv26.07_pl_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.sh.run');
        self::assertSame(QueuedBuild::STATE_RUNNING, $queue->stateForPath($wersja));

        self::assertNull($queue->stateForPath(''), 'pusta ścieżka');
    }

    private function plik(string $name, int $age): void
    {
        $path = $this->dir . '/' . $name;
        file_put_contents($path, '#!/bin/bash');
        touch($path, time() - $age);
    }
}
