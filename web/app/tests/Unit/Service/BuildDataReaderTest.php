<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Service\BuildDataReader;
use PHPUnit\Framework\TestCase;

final class BuildDataReaderTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-errorlog-test-' . uniqid();
        mkdir($this->dir . '/bv6.1/gv26.07/pl/abc', 0o750, true);
        mkdir($this->dir . '/symlinks', 0o750, true);
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . '/bv6.1/gv26.07/pl/abc/error.log');
        @unlink($this->dir . '/symlinks/abc');
        foreach (['/bv6.1/gv26.07/pl/abc', '/bv6.1/gv26.07/pl', '/bv6.1/gv26.07', '/bv6.1', '/symlinks', ''] as $sub) {
            @rmdir($this->dir . $sub);
        }
    }

    public function testCzytaLogZKataloguWersji(): void
    {
        file_put_contents($this->dir . '/bv6.1/gv26.07/pl/abc/error.log', 'blad kompilacji');

        self::assertSame('blad kompilacji', (new BuildDataReader($this->dir))->forPath('bv6.1/gv26.07/pl/abc'));
    }

    public function testCzytaLogPrzezSymlinkKompilacji(): void
    {
        file_put_contents($this->dir . '/bv6.1/gv26.07/pl/abc/error.log', 'blad przez symlink');
        symlink($this->dir . '/bv6.1/gv26.07/pl/abc', $this->dir . '/symlinks/abc');

        self::assertSame('blad przez symlink', (new BuildDataReader($this->dir))->forBuild('abc', ''));
    }

    public function testBezSymlinkuUzywaSciezkiWersji(): void
    {
        file_put_contents($this->dir . '/bv6.1/gv26.07/pl/abc/error.log', 'blad bez symlinku');

        self::assertSame('blad bez symlinku', (new BuildDataReader($this->dir))->forBuild('abc', 'bv6.1/gv26.07/pl/abc'));
    }

    public function testCzytaWszystkieRodzajeDanychKompilacji(): void
    {
        file_put_contents($this->dir . '/bv6.1/gv26.07/pl/abc/status.log', 'GUID: abc');
        file_put_contents($this->dir . '/bv6.1/gv26.07/pl/abc/cmd.sh', '#!/bin/bash');
        $reader = new BuildDataReader($this->dir);

        self::assertSame('GUID: abc', $reader->forPath('bv6.1/gv26.07/pl/abc', BuildDataReader::STATUS_LOG));
        self::assertSame('#!/bin/bash', $reader->forPath('bv6.1/gv26.07/pl/abc', BuildDataReader::BUILD_SCRIPT));
        self::assertTrue(BuildDataReader::isDataFile('cmd.sh'));
        self::assertFalse(BuildDataReader::isDataFile('GUI-Generic.ino.bin'));

        unlink($this->dir . '/bv6.1/gv26.07/pl/abc/status.log');
        unlink($this->dir . '/bv6.1/gv26.07/pl/abc/cmd.sh');
    }

    public function testBrakPlikuDajeNull(): void
    {
        $reader = new BuildDataReader($this->dir);

        self::assertNull($reader->forPath('bv6.1/gv26.07/pl/abc'), 'katalog bez error.log — np. po app:maintenance:clear-errors');
        self::assertNull($reader->forBuild('abc', ''));
        self::assertNull($reader->forPath(''), 'pusta ścieżka nie może wskazywać na katalog danych');
    }
}
