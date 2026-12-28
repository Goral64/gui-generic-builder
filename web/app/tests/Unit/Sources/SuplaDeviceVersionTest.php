<?php

declare(strict_types=1);

namespace Tests\Unit\Sources;

use App\Sources\SuplaDeviceVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class SuplaDeviceVersionTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-supladevice-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testReadsVersionFromOldLayout(): void
    {
        $this->versionFile('SuplaDevice', "#ifndef SRC_SUPLA_VERSION_H_\n#define SUPLA_SHORT_VERSION \"25.11\"\nconst char suplaDeviceVersion[] = \"SDK \" SUPLA_SHORT_VERSION \"-dev\";\n");

        self::assertSame('25.11', SuplaDeviceVersion::fromSourceDir($this->dir));
    }

    public function testReadsVersionFromNewLayout(): void
    {
        $this->versionFile('supla-device', "// SPDX-License-Identifier: GPL-2.0-or-later\n#define SUPLA_SHORT_VERSION \"26.09.01\"\n");

        self::assertSame('26.09.01', SuplaDeviceVersion::fromSourceDir($this->dir));
    }

    public function testMissingSourcesGiveNull(): void
    {
        self::assertNull(SuplaDeviceVersion::fromSourceDir($this->dir));
        self::assertNull(SuplaDeviceVersion::fromFile($this->dir . '/brak.h'));
    }

    public function testFileWithoutDefineGivesNull(): void
    {
        $this->versionFile('SuplaDevice', "const char suplaDeviceVersion[] = \"SDK 1.0\";\n");

        self::assertNull(SuplaDeviceVersion::fromSourceDir($this->dir));
    }

    public function testSeparateLibrariesGiveVersionOfSoc(): void
    {
        $this->versionFile('supla-device', "#define SUPLA_SHORT_VERSION \"26.09.01\"\n");
        $this->versionFile('supla-device-esp32', "#define SUPLA_SHORT_VERSION \"26.12.04\"\n");

        self::assertSame('26.09.01', SuplaDeviceVersion::fromSourceDir($this->dir, 'esp8266'));
        self::assertSame('26.09.01', SuplaDeviceVersion::fromSourceDir($this->dir, 'esp8285'));
        self::assertSame('26.12.04', SuplaDeviceVersion::fromSourceDir($this->dir, 'esp32'));
        self::assertSame('26.12.04', SuplaDeviceVersion::fromSourceDir($this->dir, 'esp32c6'));
        self::assertNull(SuplaDeviceVersion::fromSourceDir($this->dir, ''));
        self::assertSame('ESP8266/ESP8285 26.09.01, ESP32 26.12.04', SuplaDeviceVersion::fromSourceDir($this->dir));
    }

    public function testSingleLibraryIgnoresSoc(): void
    {
        $this->versionFile('supla-device', "#define SUPLA_SHORT_VERSION \"26.09.01\"\n");

        self::assertSame('26.09.01', SuplaDeviceVersion::fromSourceDir($this->dir, 'esp8266'));
        self::assertSame('26.09.01', SuplaDeviceVersion::fromSourceDir($this->dir, 'esp32s3'));
    }

    private function versionFile(string $library, string $content): void
    {
        (new Filesystem())->dumpFile($this->dir . '/lib/' . $library . '/src/supla/version.h', $content);
    }
}
