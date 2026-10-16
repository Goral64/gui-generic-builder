<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\ContainerState;
use App\Monitoring\StatusStore;
use App\State\StateStore;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class StatusStoreTest extends TestCase
{
    private StatusStore $store;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement(
            'CREATE TABLE app_state (name VARCHAR(64) NOT NULL PRIMARY KEY, data TEXT NOT NULL, updated_at DATETIME NOT NULL)',
        );
        // Katalog danych bez dawnego pliku runtime/status.json
        $this->store = new StatusStore(new StateStore($connection, sys_get_temp_dir() . '/ggb-status-test-' . uniqid()));
    }

    public function testBrakStanuDajePustyStan(): void
    {
        self::assertSame([], $this->store->read());
    }

    public function testZapisujeStanUslugDyskuIBazy(): void
    {
        $store = $this->store;
        $container = ContainerState::fromInspectLine('/ggb_web|running|2026-09-20T08:14:59Z|0|web');
        self::assertNotNull($container);

        $store->write([$container], ['total' => 100, 'free' => 40, 'usedPercent' => 60], 1024, ['bv' => 2048]);
        $data = $store->read();

        self::assertSame(['total' => 100, 'free' => 40, 'usedPercent' => 60], $data['disk']);
        self::assertSame(1024, $data['databaseBytes']);
        self::assertSame(['bv' => 2048], $data['dataDirSizes']);
        self::assertSame(
            [['name' => 'ggb_web', 'service' => 'web', 'status' => 'running', 'startedAt' => '2026-09-20T08:14:59Z', 'restarts' => 0, 'healthy' => true]],
            $data['containers'],
        );
        self::assertIsInt($data['updatedAt']);
    }

    public function testBrakNowegoPomiaruZachowujePoprzednieRozmiary(): void
    {
        $store = $this->store;
        $store->write([], ['total' => 100, 'free' => 40, 'usedPercent' => 60], 1024, ['bv' => 2048]);
        $measuredAt = $store->read()['dataDirSizesAt'];

        // null = pomiar pominięty w tym przebiegu (liczony najwyżej raz na godzinę)
        $store->write([], ['total' => 100, 'free' => 30, 'usedPercent' => 70], 2048, null);
        $data = $store->read();

        self::assertSame(['bv' => 2048], $data['dataDirSizes'], 'rozmiary katalogów zostają z poprzedniego pomiaru');
        self::assertSame($measuredAt, $data['dataDirSizesAt']);
        self::assertSame(['total' => 100, 'free' => 30, 'usedPercent' => 70], $data['disk'], 'reszta stanu jest odświeżana co przebieg');
    }

    public function testRozmiaryWymagajaPrzeliczeniaGdyBrakPomiaruLubJestStary(): void
    {
        $store = $this->store;
        self::assertTrue($store->sizesExpired(), 'brak pomiaru = trzeba policzyć');

        $store->write([], ['total' => 1, 'free' => 1, 'usedPercent' => 0], 0, ['bv' => 1]);
        self::assertFalse($store->sizesExpired(), 'świeży pomiar nie wymaga powtórzenia');
    }
}
