<?php

declare(strict_types=1);

namespace Tests\Unit\Arduino;

use App\Arduino\CoreVersions;
use PHPUnit\Framework\TestCase;

final class CoreVersionsTest extends TestCase
{
    private const ESP32 = ['2.0.17', '3.0.7', '3.1.0', '3.1.0-RC3', '3.1.1', '3.1.2', '3.2.0', '3.3.0-alpha1', '3.3.12', '3.3.9'];

    public function testDwieStarszeZainstalowanaINowsze(): void
    {
        self::assertSame(['3.0.7', '3.1.0', '3.1.1', '3.1.2', '3.2.0', '3.3.9', '3.3.12'], CoreVersions::selectable(self::ESP32, '3.1.1'));
    }

    public function testNajnowszaZainstalowana(): void
    {
        self::assertSame(['3.2.0', '3.3.9', '3.3.12'], CoreVersions::selectable(self::ESP32, '3.3.12'));
    }

    public function testNajstarszaZainstalowana(): void
    {
        self::assertSame('2.0.17', CoreVersions::selectable(self::ESP32, '2.0.17')[0]);
    }

    public function testZainstalowanaSpozaListyZostajeDodana(): void
    {
        // np. wersja z obrazu, której nie ma już w indeksie
        self::assertSame(['3.0.7', '3.1.0', '3.1.1'], CoreVersions::selectable(['3.0.7', '3.1.1'], '3.1.0'));
    }

    public function testPunktOdniesieniaToNizszaZZainstalowanejIBazowej(): void
    {
        // Po instalacji 3.3.12 powrót do bazowej 3.1.1 jednym wyborem
        self::assertSame(['3.0.7', '3.1.0', '3.1.1', '3.1.2', '3.2.0', '3.3.9', '3.3.12'], CoreVersions::selectable(self::ESP32, '3.3.12', '3.1.1'));
        // Bazowa wyższa od zainstalowanej — liczy się zainstalowana
        self::assertSame('3.0.7', CoreVersions::selectable(self::ESP32, '3.1.1', '3.3.12')[0]);
    }

    public function testWydaniaZGithubaZPrzedrostkiem(): void
    {
        $releases = ['v1.5.1', 'v1.5.0', 'v1.4.1', 'v1.2.0', 'v1.1.1', 'v1.1.0', 'v1.0.4', 'v1.6.0-rc.1'];

        self::assertSame(['1.0.4', '1.1.0', '1.1.1', '1.2.0', '1.4.1', '1.5.0', '1.5.1'], CoreVersions::selectable($releases, '1.1.1'));
        self::assertSame('1.5.1', CoreVersions::latest($releases));
    }

    public function testBrakWydan(): void
    {
        self::assertSame([], CoreVersions::selectable([], ''));
        self::assertSame('', CoreVersions::latest(['3.3.0-alpha1']));
    }
}
