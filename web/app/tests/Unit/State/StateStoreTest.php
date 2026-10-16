<?php

declare(strict_types=1);

namespace Tests\Unit\State;

use App\State\StateStore;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class StateStoreTest extends TestCase
{
    private string $dir;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-state-test-' . uniqid();
        mkdir($this->dir . '/runtime', 0o750, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testZapisIOdczytZBazy(): void
    {
        $store = new StateStore(self::baza(), $this->dir);

        $store->put(StateStore::ARDUINO_CORES, ['esp8266' => ['installed' => '3.1.2']]);
        $store->put(StateStore::ARDUINO_CORES, ['esp8266' => ['installed' => '3.1.3']]);

        // Nowy egzemplarz — bez pamięci podręcznej, odczyt faktycznie z bazy
        $fresh = new StateStore($this->connection, $this->dir);
        self::assertSame(['esp8266' => ['installed' => '3.1.3']], $fresh->get(StateStore::ARDUINO_CORES));
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM app_state'));
    }

    public function testBrakWBazieCzytaDawnyPlik(): void
    {
        file_put_contents($this->dir . '/boards.json', '{"Generic ESP8266 Module":{"id":"esp8266:esp8266:generic"}}');
        $store = new StateStore(self::baza(), $this->dir);

        self::assertNull($store->fromDatabase(StateStore::ARDUINO_BOARDS));
        self::assertSame(['Generic ESP8266 Module' => ['id' => 'esp8266:esp8266:generic']], $store->get(StateStore::ARDUINO_BOARDS));
    }

    public function testBazaMaPierwszenstwoPrzedPlikiem(): void
    {
        file_put_contents($this->dir . '/runtime/status.json', '{"updatedAt":1}');
        $store = new StateStore(self::baza(), $this->dir);
        $store->put(StateStore::RUNTIME_STATUS, ['updatedAt' => 2]);

        self::assertSame(['updatedAt' => 2], $store->get(StateStore::RUNTIME_STATUS));
    }

    public function testBezBazyTylkoPlikiAZapisZglaszaBlad(): void
    {
        file_put_contents($this->dir . '/sources-sync.status.json', '{"ok":true}');
        $store = new StateStore(null, $this->dir);

        self::assertSame(['ok' => true], $store->get(StateStore::SOURCES_SYNC));
        $this->expectException(\RuntimeException::class);
        $store->put(StateStore::SOURCES_SYNC, ['ok' => false]);
    }

    public function testBrakTabeliNieBlokujeOdczytuZPliku(): void
    {
        // Wdrożenie kodu przed wykonaniem migracji
        file_put_contents($this->dir . '/cores.json', '{"esp32":{"installed":"3.0.7"}}');
        $store = new StateStore(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $this->dir);

        self::assertSame(['esp32' => ['installed' => '3.0.7']], $store->get(StateStore::ARDUINO_CORES));
    }

    public function testNieczytelnyPlikToBrakDanych(): void
    {
        file_put_contents($this->dir . '/cores.json', 'to nie jest JSON');

        self::assertNull((new StateStore(null, $this->dir))->get(StateStore::ARDUINO_CORES));
    }

    private function baza(): Connection
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement(
            'CREATE TABLE app_state (name VARCHAR(64) NOT NULL PRIMARY KEY, data TEXT NOT NULL, updated_at DATETIME NOT NULL)',
        );

        return $this->connection;
    }
}
