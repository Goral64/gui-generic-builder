<?php

declare(strict_types=1);

namespace Tests\Unit\EspWebTools;

use App\EspWebTools\EspWebToolsVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EspWebToolsVersionTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-ewt-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testReadsVersionFile(): void
    {
        $this->bundleFile('version.json', '{"version": "10.1.0", "describe": "10.1.0-6-gc2894b8", "commit": "c2894b8", "commit_date": "2025-02-06"}');

        $version = new EspWebToolsVersion($this->dir);
        self::assertSame('10.1.0', $version->version());
        self::assertSame('10.1.0-6-gc2894b8', $version->details()['describe']);
    }

    public function testFallsBackToBundle(): void
    {
        $this->bundleFile('install-dialog-abc.js', 'x;console.log("ESP Web Tools 10.4.0 by Open Home Foundation; https://esphome.github.io/esp-web-tools/");');

        self::assertSame('10.4.0', (new EspWebToolsVersion($this->dir))->version());
    }

    public function testUnknownVersion(): void
    {
        self::assertNull((new EspWebToolsVersion($this->dir))->version());
    }

    private function bundleFile(string $name, string $content): void
    {
        (new Filesystem())->dumpFile($this->dir . EspWebToolsVersion::BUNDLE_DIR . '/' . $name, $content);
    }
}
