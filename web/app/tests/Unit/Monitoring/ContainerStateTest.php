<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\ContainerState;
use PHPUnit\Framework\TestCase;

final class ContainerStateTest extends TestCase
{
    public function testParsujeWierszInspekcji(): void
    {
        $state = ContainerState::fromInspectLine('/ggb_web|running|2026-09-20T08:14:59.545861114Z|2|web');

        self::assertNotNull($state);
        self::assertSame('ggb_web', $state->name);
        self::assertSame('web', $state->service);
        self::assertSame('running', $state->status);
        self::assertSame('2026-09-20T08:14:59.545861114Z', $state->startedAt);
        self::assertSame(2, $state->restarts);
        self::assertTrue($state->isHealthy());
    }

    public function testZatrzymanaUslugaJestNiezdrowa(): void
    {
        $state = ContainerState::fromInspectLine('/ggb_platformio|exited|2026-09-20T08:14:59Z|0|platformio');

        self::assertNotNull($state);
        self::assertFalse($state->isHealthy());
    }

    public function testKontenerInitMozeByaZakonczony(): void
    {
        $state = ContainerState::fromInspectLine('/ggb_init|exited|2026-09-20T09:01:41Z|0|init');

        self::assertNotNull($state);
        self::assertTrue($state->isHealthy(), 'init kończy pracę po wykonaniu zadania');
    }

    public function testPustaDataStartuDajeNull(): void
    {
        $state = ContainerState::fromInspectLine('/ggb_db|created|0001-01-01T00:00:00Z|0|db');

        self::assertNotNull($state);
        self::assertNull($state->startedAt);
    }

    public function testNiepelnyWierszJestPomijany(): void
    {
        self::assertNull(ContainerState::fromInspectLine(''));
        self::assertNull(ContainerState::fromInspectLine('/ggb_web|running'));
    }

    public function testTablicaZawieraOcenneStanu(): void
    {
        $state = ContainerState::fromInspectLine('/ggb_web|running|2026-09-20T08:14:59Z|0|web');

        self::assertNotNull($state);
        self::assertSame(
            ['name' => 'ggb_web', 'service' => 'web', 'status' => 'running', 'startedAt' => '2026-09-20T08:14:59Z', 'restarts' => 0, 'healthy' => true],
            $state->toArray(),
        );
    }
}
