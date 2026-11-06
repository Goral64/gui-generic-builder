<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\ResourceCheck;
use PHPUnit\Framework\TestCase;

final class ResourceCheckTest extends TestCase
{
    /**
     * @return array{cpus: int, load: list<float>, memTotal: int, memAvailable: int, threads: int, threadsMax: int, compilers: int, zombies: int}
     */
    private function system(int $compilers = 0, int $zombies = 0, int $threads = 1000, int $memAvailable = 8 << 30): array
    {
        return ['cpus' => 16, 'load' => [1.0, 1.0, 1.0], 'memTotal' => 32 << 30, 'memAvailable' => $memAvailable,
            'threads' => $threads, 'threadsMax' => 100000, 'compilers' => $compilers, 'zombies' => $zombies];
    }

    public function testLiczbaProcesowJakWSkrypcieKompilacji(): void
    {
        self::assertSame(9, ResourceCheck::compilers(3, 16, 3), 'ustawiona wartość × kompilacje');
        self::assertSame(16, ResourceCheck::compilers(0, 16, 3), 'rdzenie dzielone między kompilacje');
        self::assertSame(10, ResourceCheck::compilers(0, 4, 5), 'najmniej 2 na kompilację');
    }

    public function testBezOstrzezenWNormalnymStanie(): void
    {
        // 3 kompilacje dzielą 16 rdzeni, zapas ×2
        self::assertSame([], (new ResourceCheck())->warnings($this->system(compilers: 30), 0, 3, 5));
    }

    public function testZaDuzoProcesowKompilatora(): void
    {
        $warnings = (new ResourceCheck())->warnings($this->system(compilers: 984), 0, 3, 5);

        self::assertCount(1, $warnings);
        self::assertStringContainsString('984', $warnings[0]);
        self::assertStringContainsString('najwyżej 32', $warnings[0]);
    }

    public function testZombieWKontenerachKompilacji(): void
    {
        self::assertSame([], (new ResourceCheck())->warnings($this->system(zombies: 3), 0, 3, 5));
        $warnings = (new ResourceCheck())->warnings($this->system(zombies: 700), 0, 3, 5);

        self::assertCount(1, $warnings);
        self::assertStringContainsString('700', $warnings[0]);
    }

    public function testMaloWatkowIPamieci(): void
    {
        $warnings = (new ResourceCheck())->warnings($this->system(threads: 90000, memAvailable: 1 << 30), 0, 3, 5);

        self::assertCount(2, $warnings);
    }
}
