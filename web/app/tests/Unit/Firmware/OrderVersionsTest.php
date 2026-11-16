<?php

declare(strict_types=1);

namespace Tests\Unit\Firmware;

use App\Firmware\Hash;
use App\Firmware\OrderVersions;
use App\Repository\FirmwareBuildVersionRepository;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Ścieżki wersji zamówienia i wybór wersji do wydania.
 * Stałe globalne starego kodu (DATA_DIR, wersje) — każdy test w osobnym procesie.
 */
final class OrderVersionsTest extends TestCase
{
    private const HASH = 'bdc3f884fcd5839567b465727f51eecb';

    private string $dataDir = '';

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWersjaFirmwareZeSciezki(): void
    {
        $this->defineLegacyConstants();

        self::assertSame('26.09.23', OrderVersions::guiVersionOf('bv6.1/gv26.09.23/pl/' . self::HASH));
        self::assertSame('26.09.23', OrderVersions::guiVersionOf('fork-test/bv6.1/gv26.09.23/en/' . self::HASH));
        self::assertSame('', OrderVersions::guiVersionOf(''));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testBiezacaWersjaTylkoPrzyZgodnychWersjachBuilderaIFirmware(): void
    {
        $this->defineLegacyConstants();

        self::assertTrue(OrderVersions::isCurrent('bv6.1/gv26.09.23/pl/' . self::HASH));
        self::assertTrue(OrderVersions::isCurrent('test/bv6.1/gv26.09.23/pl/' . self::HASH));
        self::assertFalse(OrderVersions::isCurrent('bv6.1/gv26.09.22/pl/' . self::HASH));
        self::assertFalse(OrderVersions::isCurrent('bv6.0/gv26.09.23/pl/' . self::HASH));
        self::assertFalse(OrderVersions::isCurrent(''));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNowaWersjaZachowujeTrybIJezykAPustyJezykZastepujePolskim(): void
    {
        $this->defineLegacyConstants();

        $order = Hash::getFromFilePatch('fork/bv6.0/gv26.09.01/en/' . self::HASH);
        self::assertSame('fork/bv6.1/gv26.09.23/en/' . self::HASH, OrderVersions::newPath($order, self::HASH));

        $dawne = Hash::getFromFilePatch('bv6.0/gv26.09.01//' . self::HASH);
        self::assertSame('bv6.1/gv26.09.23/pl/' . self::HASH, OrderVersions::newPath($dawne, self::HASH));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDoWydaniaIdzieNajnowszaGotowaWersjaZPlikiemFirmware(): void
    {
        $this->defineLegacyConstants();
        $bezPliku = 'bv6.1/gv26.09.23/pl/' . self::HASH;
        $zPlikiem = 'bv6.1/gv26.09.22/pl/' . self::HASH;
        mkdir($this->dataDir . '/' . $zPlikiem, 0o777, true);
        touch($this->dataDir . '/' . $zPlikiem . '/GUI-Generic.ino.bin');
        $versions = $this->createStub(FirmwareBuildVersionRepository::class);
        $versions->method('findPathsForHash')->willReturn([
            ['path' => 'bv6.1/gv26.09.24/pl/' . self::HASH, 'status' => 'error'],
            ['path' => $bezPliku, 'status' => 'ready'],
            ['path' => $zPlikiem, 'status' => 'ready'],
        ]);
        $orderVersions = new OrderVersions($versions);

        self::assertSame($zPlikiem, $orderVersions->currentPath(self::HASH));
        // Podgląd błędu: ostatnia zakończona kompilacja, także nieudana
        self::assertSame('bv6.1/gv26.09.24/pl/' . self::HASH, $orderVersions->finishedPath(self::HASH));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testBezBazyINieMaSymlinkuNieMaCzegoWydac(): void
    {
        $this->defineLegacyConstants();
        $orderVersions = new OrderVersions();

        self::assertSame('', $orderVersions->currentPath(self::HASH));
        self::assertSame('', $orderVersions->finishedPath(self::HASH));
        self::assertFalse($orderVersions->hasBuildError(''));
        self::assertNull($orderVersions->buildData('', 'error.log'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDaneKompilacjiZBazyAZapasowoZPliku(): void
    {
        $this->defineLegacyConstants();
        $path = 'bv6.1/gv26.09.23/pl/' . self::HASH;
        mkdir($this->dataDir . '/' . $path, 0o777, true);
        file_put_contents($this->dataDir . '/' . $path . '/status.log', 'z pliku');
        $versions = $this->createStub(FirmwareBuildVersionRepository::class);
        $versions->method('findBuildData')->willReturn(
            ['status' => 'error', 'errorLog' => 'z bazy', 'statusLog' => null, 'buildScript' => null],
        );
        $orderVersions = new OrderVersions($versions);

        self::assertSame('z bazy', $orderVersions->buildData($path, 'error.log'));
        self::assertSame('z pliku', $orderVersions->buildData($path, 'status.log'));
        self::assertNull($orderVersions->buildData($path, 'cmd.sh'));
        self::assertTrue($orderVersions->hasBuildError($path));
    }

    private function defineLegacyConstants(): void
    {
        $this->dataDir = sys_get_temp_dir() . '/ggb-order-versions-' . bin2hex(random_bytes(4));
        mkdir($this->dataDir, 0o777, true);
        // Test działa w osobnym procesie — sprzątanie na jego końcu
        $dir = $this->dataDir;
        register_shutdown_function(static function () use ($dir): void {
            exec('rm -rf ' . escapeshellarg($dir));
        });
        \define('TEST', false);
        \define('DATA_DIR', $this->dataDir);
        \define('BUILDER_PATH_VERSION', '6.1');
        \define('GUI_VERSION', '26.09.23');
    }
}
