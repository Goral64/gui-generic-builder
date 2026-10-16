<?php

declare(strict_types=1);

namespace Tests\Unit\DataSync;

use App\DataSync\VersionDirectory;
use PHPUnit\Framework\TestCase;

final class VersionDirectoryTest extends TestCase
{
    private const HASH = '0123456789abcdef0123456789abcdef';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-version-dir-test-' . uniqid();
        mkdir($this->dir, 0o750, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testRozpoznajeWersjeGlowna(): void
    {
        $version = VersionDirectory::fromPath('bv6.1/gv26.07.02a/pl/' . self::HASH);

        self::assertNotNull($version);
        self::assertSame(self::HASH, $version->hash);
        self::assertSame('6.1', $version->builderVer);
        self::assertSame('26.07.02a', $version->guiVer);
        self::assertSame('pl', $version->lang);
        self::assertFalse($version->testMode);
    }

    public function testRozpoznajeWersjeTestowa(): void
    {
        $version = VersionDirectory::fromPath('test/bv6.1/gv26.09/en/' . self::HASH);

        self::assertNotNull($version);
        self::assertTrue($version->testMode);
        self::assertSame('en', $version->lang);
        self::assertSame('test/bv6.1/gv26.09/en/' . self::HASH, $version->path);
    }

    public function testSciezkaBezJezyka(): void
    {
        // Dawne zamówienia: katalog bv…/gv…/<hash>, w zamówieniu i symlinku ścieżka z „//”
        $version = VersionDirectory::fromPath('bv6.1/gv25.02.11//' . self::HASH);

        self::assertNotNull($version);
        self::assertSame('', $version->lang);
        self::assertSame('25.02.11', $version->guiVer);
    }

    public function testSkanZnajdujeKatalogBezJezyka(): void
    {
        $this->katalog('bv6.1/gv25.02.11/' . self::HASH);
        touch($this->dir . '/bv6.1/gv25.02.11/' . self::HASH . '/' . VersionDirectory::FIRMWARE_FILE);

        $versions = VersionDirectory::scan($this->dir);

        self::assertCount(1, $versions);
        self::assertSame('bv6.1/gv25.02.11//' . self::HASH, $versions[0]->path);
        self::assertSame(VersionDirectory::STATUS_READY, $versions[0]->status($this->dir), 'podwójny ukośnik nie przeszkadza w dostępie do plików');
    }

    public function testOdrzucaInneSciezki(): void
    {
        self::assertNull(VersionDirectory::fromPath('bv6.1/gv26.07/pl/nie-hash'));
        self::assertNull(VersionDirectory::fromPath('bv6.1/gv26.07/' . self::HASH));
        self::assertNull(VersionDirectory::fromPath('code/gv26.07/pl/' . self::HASH));
        self::assertNull(VersionDirectory::fromPath('bv6.1/gv26.07/pl/' . self::HASH . '/cmd.sh'));
        // Ścieżki spotkane na produkcji: hash albo wersja w miejscu języka
        self::assertNull(VersionDirectory::fromPath('bv6.1/gv26.04.17/' . self::HASH . '/' . self::HASH));
        self::assertNull(VersionDirectory::fromPath('bv6.0/gv25.02.11/gv25.02.02b/' . self::HASH));
    }

    public function testSkanPomijaPlikiIObceKatalogi(): void
    {
        $this->katalog('bv6.1/gv26.07/pl/' . self::HASH);
        $this->katalog('test/bv6.1/gv26.09/pl/' . self::HASH);
        $this->katalog('bv6.1/gv26.07/pl/niepoprawny');
        touch($this->dir . '/bv6.1/gv26.07/pl/' . str_repeat('a', 32));

        $this->katalog('bv6.1/gv26.07/' . self::HASH . '/' . self::HASH);
        $rejected = [];

        $paths = array_map(static fn(VersionDirectory $v): string => $v->path, VersionDirectory::scan($this->dir, $rejected));

        // Zewnętrzny katalog bv…/gv…/<hash> to wersja bez języka (tak wskazuje go symlink na produkcji),
        // zagnieżdżony <hash>/<hash> jest odrzucany
        self::assertSame([
            'bv6.1/gv26.07//' . self::HASH,
            'bv6.1/gv26.07/pl/' . self::HASH,
            'test/bv6.1/gv26.09/pl/' . self::HASH,
        ], $paths);
        self::assertSame(['bv6.1/gv26.07/' . self::HASH . '/' . self::HASH, 'bv6.1/gv26.07/pl/niepoprawny'], $rejected);
    }

    public function testStatusZPlikow(): void
    {
        $path = 'bv6.1/gv26.07/pl/' . self::HASH;
        $this->katalog($path);
        $version = VersionDirectory::fromPath($path);
        self::assertNotNull($version);

        self::assertSame(VersionDirectory::STATUS_OUTDATED, $version->status($this->dir));

        touch($this->dir . '/' . $path . '/' . VersionDirectory::FIRMWARE_FILE);
        self::assertSame(VersionDirectory::STATUS_READY, $version->status($this->dir));

        // Log błędu ma pierwszeństwo — tak samo rozstrzyga app:build:set-status
        touch($this->dir . '/' . $path . '/error.log');
        self::assertSame(VersionDirectory::STATUS_ERROR, $version->status($this->dir));
    }

    public function testCzasPowstaniaZeSkryptuKompilacji(): void
    {
        $path = 'bv6.1/gv26.07/pl/' . self::HASH;
        $this->katalog($path);
        touch($this->dir . '/' . $path . '/cmd.sh', 1_700_000_000);
        $version = VersionDirectory::fromPath($path);
        self::assertNotNull($version);

        self::assertSame(1_700_000_000, $version->createdAt($this->dir));
    }

    private function katalog(string $path): void
    {
        mkdir($this->dir . '/' . $path, 0o750, true);
    }
}
