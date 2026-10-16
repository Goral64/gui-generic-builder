<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use App\Security\FirmwareRequest;
use PHPUnit\Framework\TestCase;

final class FirmwareRequestTest extends TestCase
{
    private const HASH = '0123456789abcdef0123456789abcdef';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-firmware-request-' . uniqid();
        mkdir($this->dir . '/bv6.1/gv26.07/pl/' . self::HASH, 0o750, true);
        mkdir($this->dir . '/symlinks', 0o750, true);
        file_put_contents($this->dir . '/bv6.1/gv26.07/pl/' . self::HASH . '/GUI-Generic.ino.bin', 'firmware');
        symlink($this->dir . '/bv6.1/gv26.07/pl/' . self::HASH, $this->dir . '/symlinks/' . self::HASH);
        file_put_contents(sys_get_temp_dir() . '/ggb-poza-katalogiem-danych.txt', 'sekret');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        @unlink(sys_get_temp_dir() . '/ggb-poza-katalogiem-danych.txt');
    }

    public function testHashZamowienia(): void
    {
        self::assertTrue(FirmwareRequest::isHash(self::HASH));
        self::assertFalse(FirmwareRequest::isHash('../../etc/passwd'));
        self::assertFalse(FirmwareRequest::isHash(strtoupper(self::HASH)));
        self::assertFalse(FirmwareRequest::isHash(self::HASH . '/x'));
        self::assertFalse(FirmwareRequest::isHash(null));
        self::assertFalse(FirmwareRequest::isHash(['tablica']));
    }

    public function testRozbiorParametruBinaries(): void
    {
        self::assertSame(['hash' => self::HASH, 'file' => 'GUI-Generic.ino.bin'], FirmwareRequest::parseBinary(self::HASH . '/GUI-Generic.ino.bin'));
        self::assertSame(['hash' => self::HASH, 'file' => 'boot_app0.bin'], FirmwareRequest::parseBinary(self::HASH . '/boot_app0.bin'));

        foreach ([
            '../../etc/hostname',
            self::HASH . '/../../../ggb-poza-katalogiem-danych.txt',
            self::HASH . '/..',
            self::HASH . '/.hidden',
            self::HASH . '/sub/GUI-Generic.ino.bin',
            self::HASH,
            '/etc/hostname',
            123,
            null,
        ] as $value) {
            self::assertNull(FirmwareRequest::parseBinary($value), (string) json_encode($value));
        }
    }

    public function testPlikPrzezSymlinkWKataloguDanych(): void
    {
        $path = FirmwareRequest::fileInDataDir($this->dir, $this->dir . '/symlinks/' . self::HASH . '/GUI-Generic.ino.bin');

        self::assertSame(realpath($this->dir . '/bv6.1/gv26.07/pl/' . self::HASH . '/GUI-Generic.ino.bin'), $path);
    }

    public function testPlikPozaKatalogiemDanychJestOdrzucany(): void
    {
        $other = '0123456789abcdef0123456789abcdee';
        symlink(sys_get_temp_dir(), $this->dir . '/symlinks/' . $other);

        self::assertNull(FirmwareRequest::fileInDataDir($this->dir, $this->dir . '/symlinks/' . $other . '/ggb-poza-katalogiem-danych.txt'));
        self::assertNull(FirmwareRequest::fileInDataDir($this->dir, $this->dir . '/../ggb-poza-katalogiem-danych.txt'));
    }

    public function testBrakPlikuLubKatalogToNull(): void
    {
        self::assertNull(FirmwareRequest::fileInDataDir($this->dir, $this->dir . '/symlinks/' . self::HASH . '/partitions.bin'));
        self::assertNull(FirmwareRequest::fileInDataDir($this->dir, $this->dir . '/symlinks/' . self::HASH));
    }
}
