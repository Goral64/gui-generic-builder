<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\ResourceCheck;
use PHPUnit\Framework\TestCase;

final class ResourceCheckTest extends TestCase
{
    /**
     * @return array{cpus: int, load: list<float>, memTotal: int, memAvailable: int, threads: int, threadsMax: int, compilers: int}
     */
    private function system(int $compilers = 0, int $threads = 1000, int $memAvailable = 8 << 30): array
    {
        return ['cpus' => 16, 'load' => [1.0, 1.0, 1.0], 'memTotal' => 32 << 30, 'memAvailable' => $memAvailable,
            'threads' => $threads, 'threadsMax' => 100000, 'compilers' => $compilers];
    }

    public function testLiczbaProcesowJakWSkrypcieKompilacji(): void
    {
        self::assertSame(3, ResourceCheck::jobs(3, 16, 5), 'ustawiona wartość');
        self::assertSame(3, ResourceCheck::jobs(0, 16, 5), 'rdzenie / wspólny limit');
        self::assertSame(2, ResourceCheck::jobs(0, 4, 5), 'najmniej 2');
    }

    public function testBezOstrzezenWNormalnymStanie(): void
    {
        // 3 kompilacje × 3 procesy, zapas ×2
        self::assertSame([], (new ResourceCheck())->warnings($this->system(compilers: 18), 0, 3, 5));
    }

    public function testZaDuzoProcesowKompilatora(): void
    {
        $warnings = (new ResourceCheck())->warnings($this->system(compilers: 984), 0, 3, 5);

        self::assertCount(1, $warnings);
        self::assertStringContainsString('984', $warnings[0]);
        self::assertStringContainsString('najwyżej 18', $warnings[0]);
    }

    public function testMaloWatkowIPamieci(): void
    {
        $warnings = (new ResourceCheck())->warnings($this->system(threads: 90000, memAvailable: 1 << 30), 0, 3, 5);

        self::assertCount(2, $warnings);
    }
}
