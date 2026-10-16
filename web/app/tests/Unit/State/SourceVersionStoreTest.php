<?php

declare(strict_types=1);

namespace Tests\Unit\State;

use App\State\SourceVersionStore;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class SourceVersionStoreTest extends TestCase
{
    private string $dir;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-source-version-test-' . uniqid();
        mkdir($this->dir, 0o750, true);
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement(
            'CREATE TABLE source_versions (id INTEGER PRIMARY KEY AUTOINCREMENT, instance VARCHAR(30) NOT NULL UNIQUE,
             version VARCHAR(20) NOT NULL, changed_at DATETIME NOT NULL, checked_at DATETIME NOT NULL)',
        );
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testZapisIZmianaWersji(): void
    {
        $store = new SourceVersionStore($this->connection, $this->dir);

        self::assertTrue($store->set('guiVer', '26.07.02a'), 'pierwszy zapis to zmiana');
        self::assertFalse($store->set('guiVer', '26.07.02a'), 'ta sama wersja to nie zmiana');
        self::assertTrue($store->set('guiVer', '26.09.01'));

        self::assertSame('26.09.01', $store->get('guiVer'));
        self::assertFileDoesNotExist($this->dir . '/guiVer', 'przy działającej bazie plik nie powstaje');
    }

    public function testPotwierdzenieNajwyzejRazNaMinute(): void
    {
        $store = new SourceVersionStore($this->connection, $this->dir);
        $store->set('guiVer', '26.07.02a');
        $this->connection->executeStatement("UPDATE source_versions SET checked_at = '2026-01-01 10:00:00', changed_at = '2026-01-01 10:00:00'");

        $store->set('guiVer', '26.07.02a');
        $row = $this->connection->fetchAssociative('SELECT changed_at, checked_at FROM source_versions');

        self::assertIsArray($row);
        self::assertSame('2026-01-01 10:00:00', $row['changed_at'], 'bez zmiany wersji data zmiany zostaje');
        self::assertNotSame('2026-01-01 10:00:00', $row['checked_at'], 'stare potwierdzenie jest odświeżane');

        $checked = $row['checked_at'];
        $store->set('guiVer', '26.07.02a');
        self::assertSame($checked, $this->connection->fetchOne('SELECT checked_at FROM source_versions'), 'świeże potwierdzenie nie jest zapisywane ponownie');
    }

    public function testBrakWpisuWBazieCzytaDawnyPlik(): void
    {
        file_put_contents($this->dir . '/builderVer', "6.1.10\n");
        $store = new SourceVersionStore($this->connection, $this->dir);

        self::assertSame('6.1.10', $store->get('builderVer'));
        self::assertNull($store->get('guiVerFork'));
    }

    public function testBazaMaPierwszenstwoPrzedPlikiem(): void
    {
        file_put_contents($this->dir . '/guiVer', '26.03.10');
        $store = new SourceVersionStore($this->connection, $this->dir);
        $store->set('guiVer', '26.07.02a');

        self::assertSame('26.07.02a', $store->get('guiVer'));
    }

    public function testBezBazyZapisDoPliku(): void
    {
        $store = new SourceVersionStore(null, $this->dir);

        self::assertTrue($store->set('guiVerTest', '26.03.02'));
        self::assertFalse($store->set('guiVerTest', '26.03.02'));
        self::assertSame('26.03.02', $store->get('guiVerTest'));
    }

    public function testAwariaBazyZapisujeDoPliku(): void
    {
        // Brak tabeli — np. wdrożenie przed migracją albo niedostępna baza
        $store = new SourceVersionStore(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $this->dir);

        $store->set('guiVer', '26.07.02a');

        self::assertSame('26.07.02a', $store->get('guiVer'));
        self::assertStringEqualsFile($this->dir . '/guiVer', '26.07.02a');
    }

    public function testPustaWersjaNieJestZapisywana(): void
    {
        $store = new SourceVersionStore($this->connection, $this->dir);

        self::assertFalse($store->set('builderVer', '  '));
        self::assertNull($store->get('builderVer'));
    }
}
