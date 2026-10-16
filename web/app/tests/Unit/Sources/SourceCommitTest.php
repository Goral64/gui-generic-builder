<?php

declare(strict_types=1);

namespace Tests\Unit\Sources;

use App\Sources\SourceCommit;
use App\Sources\SourceMode;
use PHPUnit\Framework\TestCase;

final class SourceCommitTest extends TestCase
{
    private const SHA = '3afa3f82c0ffee00000000000000000000000001';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-source-commit-' . uniqid();
        mkdir($this->dir . '/github/gg/.git/refs/heads', 0o750, true);
        file_put_contents($this->dir . '/github/gg/.git/HEAD', "ref: refs/heads/main\n");
        file_put_contents($this->dir . '/github/gg/platformio.ini', "build_flags =\n    -D BUILD_VERSION='\"NEW26.10.05.11\"'\n");
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testHeadZPlikuGalezi(): void
    {
        file_put_contents($this->dir . '/github/gg/.git/refs/heads/main', self::SHA . "\n");

        self::assertSame(self::SHA, SourceCommit::localHead($this->dir . '/github/gg'));
    }

    public function testHeadZPackedRefs(): void
    {
        file_put_contents($this->dir . '/github/gg/.git/packed-refs', "# pack-refs with: peeled fully-peeled sorted\n" . self::SHA . " refs/heads/main\n");

        self::assertSame(self::SHA, SourceCommit::localHead($this->dir . '/github/gg'));
    }

    public function testOdlaczonyHead(): void
    {
        file_put_contents($this->dir . '/github/gg/.git/HEAD', self::SHA . "\n");

        self::assertSame(self::SHA, SourceCommit::localHead($this->dir . '/github/gg'));
    }

    public function testBrakRepozytorium(): void
    {
        self::assertNull(SourceCommit::localHead($this->dir . '/github/gg-fork'));
    }

    public function testZamowienieWWersjiZrodel(): void
    {
        file_put_contents($this->dir . '/github/gg/.git/refs/heads/main', self::SHA);

        self::assertSame(self::SHA, SourceCommit::forOrder(SourceMode::Main, $this->dir, 'NEW26.10.05.11'));
    }

    public function testZrodlaWInnejWersji(): void
    {
        file_put_contents($this->dir . '/github/gg/.git/refs/heads/main', self::SHA);

        self::assertNull(SourceCommit::forOrder(SourceMode::Main, $this->dir, 'NEW26.10.05.12'), 'aktualizacja źródeł jeszcze nie przeszła');
    }

    public function testAktualizacjaWToku(): void
    {
        file_put_contents($this->dir . '/github/gg/.git/refs/heads/main', self::SHA);
        file_put_contents($this->dir . '/guiVer.sh.pull', '');

        self::assertTrue(SourceCommit::updatePending($this->dir, SourceMode::Main));
        self::assertFalse(SourceCommit::updatePending($this->dir, SourceMode::Test));
        self::assertNull(SourceCommit::forOrder(SourceMode::Main, $this->dir, 'NEW26.10.05.11'));
    }

    public function testAdresApi(): void
    {
        self::assertSame(
            'https://api.github.com/repos/krycha88/SuplaDeviceGUI/commits/main',
            SourceCommit::apiUrl('https://github.com/krycha88/SuplaDeviceGUI.git', 'main'),
        );
        self::assertSame(
            'https://api.github.com/repos/Goral64/SuplaDeviceGUI/commits/fix/4-backup',
            SourceCommit::apiUrl('https://github.com/Goral64/SuplaDeviceGUI', 'fix/4-backup'),
        );
        self::assertNull(SourceCommit::apiUrl('git@github.com:krycha88/SuplaDeviceGUI.git', 'main'));
        self::assertNull(SourceCommit::apiUrl('https://github.com/krycha88/SuplaDeviceGUI.git', ''));
    }
}
