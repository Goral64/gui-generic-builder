<?php

declare(strict_types=1);

namespace Tests\Unit\Firmware;

use App\Entity\FirmwareBuild;
use App\Firmware\OrderStore;
use App\Repository\CounterRepository;
use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Liczniki wydania pliku firmware: ogólne, zamówienia i wersji, z której pochodzi plik.
 * Stałe globalne starego kodu (TEST, DATA_DIR) — każdy test w osobnym procesie.
 */
final class OrderStoreTest extends TestCase
{
    private const HASH = 'bdc3f884fcd5839567b465727f51eecb';

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testInstalacjaZwiekszaPobraniaIInstalacjeWersjiWydanegoPliku(): void
    {
        $this->defineLegacyConstants();
        $builds = $this->createMock(FirmwareBuildRepository::class);
        $builds->method('findByHash')->willReturn(new FirmwareBuild());
        $builds->expects(self::once())->method('incrementDownloads')->with(self::HASH);
        $builds->expects(self::once())->method('incrementInstalls')->with(self::HASH);
        $versions = $this->createMock(FirmwareBuildVersionRepository::class);
        $versions->expects(self::once())->method('incrementDownloads')->with('fork/bv6.1/gv26.09.23/pl/' . self::HASH);
        $versions->expects(self::once())->method('incrementInstalls')->with('fork/bv6.1/gv26.09.23/pl/' . self::HASH);
        $counters = $this->createMock(CounterRepository::class);
        $counters->expects(self::exactly(2))->method('increment');

        (new OrderStore($builds, $versions, $counters))
            ->countDownload(self::HASH, '/app_data/fork/bv6.1/gv26.09.23/pl/' . self::HASH . '/GUI-Generic.merged.bin', true);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPobranieRecznieBezInstalacji(): void
    {
        $this->defineLegacyConstants();
        $builds = $this->createMock(FirmwareBuildRepository::class);
        $builds->method('findByHash')->willReturn(new FirmwareBuild());
        $builds->expects(self::once())->method('incrementDownloads');
        $builds->expects(self::never())->method('incrementInstalls');
        $versions = $this->createMock(FirmwareBuildVersionRepository::class);
        $versions->expects(self::once())->method('incrementDownloads')->with('bv6.1/gv26.09.23/pl/' . self::HASH);
        $versions->expects(self::never())->method('incrementInstalls');

        (new OrderStore($builds, $versions, $this->createStub(CounterRepository::class)))
            ->countDownload(self::HASH, '/app_data/bv6.1/gv26.09.23/pl/' . self::HASH . '/GUI-Generic.ino.bin', false);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNieznaneZamowienieTylkoLicznikiOgolne(): void
    {
        $this->defineLegacyConstants();
        $builds = $this->createMock(FirmwareBuildRepository::class);
        $builds->method('findByHash')->willReturn(null);
        $builds->expects(self::never())->method('incrementDownloads');
        $versions = $this->createMock(FirmwareBuildVersionRepository::class);
        $versions->expects(self::never())->method('incrementDownloads');
        $counters = $this->createMock(CounterRepository::class);
        $counters->expects(self::once())->method('increment')->with('downloaded');

        (new OrderStore($builds, $versions, $counters))->countDownload(self::HASH, '/app_data/x/GUI-Generic.ino.bin', false);
    }

    private function defineLegacyConstants(): void
    {
        \define('TEST', false);
        \define('DATA_DIR', '/app_data');
        \define('BOARD', 'esp8266:esp8266:generic');
        \define('BOARD_FLASH_SIZE', 'eesz=1M64');
    }
}
