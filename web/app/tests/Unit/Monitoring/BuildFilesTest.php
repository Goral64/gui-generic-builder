<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\BuildFiles;
use PHPUnit\Framework\TestCase;

final class BuildFilesTest extends TestCase
{
    private const WERSJA = 'bv6.1/gv26.07/pl/abc';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-buildfiles-test-' . uniqid();
        mkdir($this->dir . '/' . self::WERSJA . '/podkatalog', 0o750, true);
        file_put_contents($this->dir . '/' . self::WERSJA . '/GUI-Generic.ino.bin', str_repeat('x', 1024));
        file_put_contents($this->dir . '/' . self::WERSJA . '/GUI-Generic.ino.bin.gz', str_repeat('z', 100));
        file_put_contents($this->dir . '/' . self::WERSJA . '/cmd.sh', '#!/bin/bash');
        file_put_contents($this->dir . '/' . self::WERSJA . '/status.log', 'GUID: …');
        file_put_contents($this->dir . '/' . self::WERSJA . '/error.log', 'blad');
        file_put_contents($this->dir . '/tajne.env', 'HASLO=1');
    }

    protected function tearDown(): void
    {
        foreach (['/GUI-Generic.ino.bin', '/GUI-Generic.ino.bin.gz', '/cmd.sh', '/status.log', '/error.log'] as $file) {
            @unlink($this->dir . '/' . self::WERSJA . $file);
        }
        foreach (['/tajne.env'] as $file) {
            @unlink($this->dir . $file);
        }
        foreach (['/' . self::WERSJA . '/podkatalog', '/' . self::WERSJA, '/bv6.1/gv26.07/pl', '/bv6.1/gv26.07', '/bv6.1', ''] as $sub) {
            @rmdir($this->dir . $sub);
        }
    }

    public function testListaPlikowZRozmiarami(): void
    {
        $files = (new BuildFiles($this->dir))->list(self::WERSJA);

        self::assertSame(
            ['GUI-Generic.ino.bin', 'GUI-Generic.ino.bin.gz'],
            array_column($files, 'name'),
            'tylko pliki firmware: bez podkatalogów i bez danych kompilacji (cmd.sh, status.log, error.log)',
        );
        self::assertSame(1024, $files[0]['size']);
    }

    public function testSciezkaDoIstniejacegoPliku(): void
    {
        $path = (new BuildFiles($this->dir))->path(self::WERSJA, 'GUI-Generic.ino.bin');

        self::assertNotNull($path);
        self::assertStringEndsWith('/GUI-Generic.ino.bin', $path);
    }

    public function testProbyWyjsciaPozaKatalogWersjiSaOdrzucane(): void
    {
        $files = new BuildFiles($this->dir);

        self::assertNull($files->path(self::WERSJA, '../../../../tajne.env'), 'względna ścieżka w nazwie');
        self::assertNull($files->path(self::WERSJA, '..'), 'katalog nadrzędny jako nazwa');
        self::assertNull($files->path(self::WERSJA, '/etc/passwd'), 'ścieżka bezwzględna');
        self::assertNull($files->path(self::WERSJA, 'podkatalog'), 'katalog zamiast pliku');
        self::assertNull($files->path(self::WERSJA, 'nie-ma.bin'), 'nieistniejący plik');
        self::assertNull($files->path('../..', 'tajne.env'), 'katalog wersji poza katalogiem danych');
        self::assertNull($files->path('', 'tajne.env'), 'pusta ścieżka wersji');
    }

    public function testDanychKompilacjiNieMoznaPobracJakoPliku(): void
    {
        $files = new BuildFiles($this->dir);

        foreach (['cmd.sh', 'status.log', 'error.log'] as $name) {
            self::assertNull($files->path(self::WERSJA, $name), "$name to dane w bazie, nie plik do pobrania");
        }
    }

    public function testNieistniejacyKatalogWersji(): void
    {
        self::assertSame([], (new BuildFiles($this->dir))->list('bv6.1/gv26.07/pl/usuniety'));
    }
}
