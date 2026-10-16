<?php

/**
 * GUI-Generic Builder
 * VersionTest.php — wersje G (BUILD_VERSION z platformio.ini), J (builder.json) i segment bv „B-J”
 * @author Goral64
 */

declare(strict_types=1);

namespace Tests\Unit\Config;

use Config\Version;
use PHPUnit\Framework\TestCase;

final class VersionTest extends TestCase
{
    public function testWersjaZPlatformioIni(): void
    {
        self::assertSame('26.09.23', Version::guiVersionFrom("build_flags = -D BUILD_VERSION='\"GUI-Generic 26.09.23\"'"));
        self::assertSame('NEW26.09.24.5', Version::guiVersionFrom("-D BUILD_VERSION='\"NEW26.09.24.5\"'"));
        self::assertNull(Version::guiVersionFrom(''));
    }

    public function testWersjaZBuilderJson(): void
    {
        self::assertSame('6.1.0', Version::jsonVersionFrom(['version' => '6.1.0']));
        self::assertSame('7', Version::jsonVersionFrom(['version' => 7]));
        self::assertNull(Version::jsonVersionFrom([]));
        self::assertNull(Version::jsonVersionFrom(null));
    }

    public function testPobieranieZGitHubaZawszeZLimitemCzasu(): void
    {
        self::assertSame(['http' => ['timeout' => 5]], Version::httpOptions(null));
        self::assertSame(['http' => ['timeout' => 5]], Version::httpOptions(''));
        $options = Version::httpOptions('abc');
        self::assertSame(5, $options['http']['timeout']);
        self::assertStringContainsString('Authorization: token abc', $options['http']['header'] ?? '');
    }

    public function testSegmentBvBezZnakowPsujacychSciezke(): void
    {
        self::assertSame('6.1.11-6.1.0', Version::builderPathVersion('6.1.11', '6.1.0'));
        self::assertSame('6.1.11-20260924b', Version::builderPathVersion('6.1.11', '2026/09_24 b'));
        self::assertSame('6.1.11', Version::builderPathVersion('6.1.11', null));
        self::assertSame('6.1.11', Version::builderPathVersion('6.1.11', '//'));
    }
}
