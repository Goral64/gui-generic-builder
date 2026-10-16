<?php

declare(strict_types=1);

namespace Tests\Unit\Panel;

use App\Panel\ModeVersions;
use App\Repository\SourceVersionRepository;
use App\State\SourceVersionStore;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ModeVersionsTest extends TestCase
{
    public function testWierszNaKazdyTrybZWersjamiIDataSprawdzenia(): void
    {
        $overview = $this->modeVersions([
            'guiVer' => ['version' => '26.09.22', 'checkedAt' => new DateTimeImmutable('2026-09-24 10:00:00')],
            'jsonVer' => ['version' => 'abc123', 'checkedAt' => new DateTimeImmutable('2026-09-24 10:05:00')],
            'guiVerTest' => ['version' => '26.09.23', 'checkedAt' => new DateTimeImmutable('2026-09-24 09:00:00')],
            'builderVer' => ['version' => '6.1', 'checkedAt' => new DateTimeImmutable('2026-09-24 10:00:00')],
            'builderBuildVer' => ['version' => '42', 'checkedAt' => new DateTimeImmutable('2026-09-24 10:00:00')],
        ])->overview();

        self::assertSame([
            ['label' => 'główny', 'url' => '/', 'gui' => '26.09.22', 'json' => 'abc123', 'checkedAt' => '2026-09-24 10:05:00'],
            ['label' => 'testowy', 'url' => '/test/', 'gui' => '26.09.23', 'json' => null, 'checkedAt' => '2026-09-24 09:00:00'],
            ['label' => 'fork', 'url' => '/fork/', 'gui' => null, 'json' => null, 'checkedAt' => null],
            ['label' => 'fork testowy', 'url' => '/fork-test/', 'gui' => null, 'json' => null, 'checkedAt' => null],
        ], $overview['modes']);
        self::assertSame('6.1', $overview['builder']);
        self::assertSame('42', $overview['build']);
    }

    public function testSamBuilderJsonDajeDateSprawdzenia(): void
    {
        $overview = $this->modeVersions([
            'jsonVerFork' => ['version' => 'def456', 'checkedAt' => new DateTimeImmutable('2026-09-24 08:00:00')],
        ])->overview();

        self::assertSame(
            ['label' => 'fork', 'url' => '/fork/', 'gui' => null, 'json' => 'def456', 'checkedAt' => '2026-09-24 08:00:00'],
            $overview['modes'][2],
        );
        self::assertNull($overview['builder']);
        self::assertNull($overview['build']);
    }

    public function testPustaBazaCzytaDawnePlikiBezDaty(): void
    {
        $dir = sys_get_temp_dir() . '/ggb-mode-versions-' . uniqid();
        mkdir($dir);
        file_put_contents($dir . '/guiVerTestFork', "26.01.01\n");
        file_put_contents($dir . '/builderVer', '6.0');

        try {
            $overview = $this->modeVersions([], $dir)->overview();
        } finally {
            unlink($dir . '/guiVerTestFork');
            unlink($dir . '/builderVer');
            rmdir($dir);
        }

        self::assertSame(
            ['label' => 'fork testowy', 'url' => '/fork-test/', 'gui' => '26.01.01', 'json' => null, 'checkedAt' => null],
            $overview['modes'][3],
        );
        self::assertSame('6.0', $overview['builder']);
        self::assertNull($overview['build']);
    }

    /**
     * @param array<string, array{version: string, checkedAt: DateTimeImmutable}> $details
     */
    private function modeVersions(array $details, string $dataDir = ''): ModeVersions
    {
        $repository = $this->createStub(SourceVersionRepository::class);
        $repository->method('details')->willReturn($details);

        return new ModeVersions($repository, new SourceVersionStore(null, $dataDir));
    }
}
