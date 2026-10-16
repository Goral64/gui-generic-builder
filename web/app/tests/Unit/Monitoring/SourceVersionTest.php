<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Entity\SourceVersion;
use PHPUnit\Framework\TestCase;

final class SourceVersionTest extends TestCase
{
    public function testNowyWpisMaZgodneZnacznikiCzasu(): void
    {
        $version = new SourceVersion('guiVer', '26.07.02a');

        self::assertSame('guiVer', $version->getInstance());
        self::assertSame('26.07.02a', $version->getVersion());
        self::assertSame($version->getChangedAt()->getTimestamp(), $version->getCheckedAt()->getTimestamp());
    }

    public function testPotwierdzenieTejSamejWersjiNieJestZmiana(): void
    {
        $version = new SourceVersion('guiVer', '26.07.02a');
        $changedAt = $version->getChangedAt();

        self::assertFalse($version->confirm('26.07.02a'));
        self::assertSame('26.07.02a', $version->getVersion());
        self::assertSame($changedAt->getTimestamp(), $version->getChangedAt()->getTimestamp(), 'data zmiany zostaje');
    }

    public function testNowaWersjaPrzesuwaDateZmiany(): void
    {
        $version = new SourceVersion('guiVer', '26.07.02a');

        self::assertTrue($version->confirm('26.08.01'));
        self::assertSame('26.08.01', $version->getVersion());
        self::assertSame($version->getCheckedAt()->getTimestamp(), $version->getChangedAt()->getTimestamp());
    }
}
