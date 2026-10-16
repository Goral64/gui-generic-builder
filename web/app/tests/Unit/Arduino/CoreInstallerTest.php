<?php

declare(strict_types=1);

namespace Tests\Unit\Arduino;

use App\Arduino\ArduinoCli;
use App\Arduino\CoreInstaller;
use App\Settings\SecretCipher;
use App\Settings\Section\ArduinoSettings;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsProvider;
use App\State\StateStore;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class CoreInstallerTest extends TestCase
{
    private Connection $connection;

    private StateStore $state;

    private SettingsProvider $settings;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE app_state (name VARCHAR(64) PRIMARY KEY, data TEXT NOT NULL, updated_at DATETIME NOT NULL)');
        $this->connection->executeStatement('CREATE TABLE settings (name VARCHAR(100) PRIMARY KEY, value TEXT NOT NULL, encrypted INTEGER NOT NULL, updated_at DATETIME NOT NULL)');
        $this->state = new StateStore($this->connection, sys_get_temp_dir());
        $this->state->put(StateStore::ARDUINO_CORES, [
            'esp32' => ['id' => 'esp32:esp32', 'installed' => '3.1.1', 'latest' => '3.3.12', 'available' => ['3.0.7', '3.1.0', '3.1.1', '3.3.12']],
            'esp8266' => ['id' => 'esp8266:esp8266', 'installed' => '3.1.2', 'latest' => '3.1.2', 'available' => ['3.1.0', '3.1.1', '3.1.2']],
            'arduino' => ['id' => 'arduino-cli', 'installed' => '1.1.1', 'latest' => '1.5.1', 'available' => ['1.1.1', '1.5.1']],
        ]);
        $this->settings = new SettingsProvider($this->connection, new SettingsCatalog([new ArduinoSettings()]), new SecretCipher(SecretCipher::generateKey()));
    }

    public function testZestawienieWersji(): void
    {
        $overview = $this->installer()->overview();

        self::assertSame(['cli', 'esp8266', 'esp32'], array_keys($overview));
        self::assertSame('3.3.12', $overview['esp32']['latest']);
        self::assertSame(['3.0.7', '3.1.0', '3.1.1', '3.3.12'], $overview['esp32']['available']);
        self::assertSame('', $overview['esp32']['desired']);
    }

    public function testIdentyfikatorRdzeniaGdyKatalogPusty(): void
    {
        // Po nieudanej instalacji katalog nie zawiera wpisu rdzenia — identyfikator musi pochodzić ze stałej
        $this->state->put(StateStore::ARDUINO_CORES, ['esp8266' => ['id' => 'esp8266:esp8266', 'installed' => '3.1.2']]);
        $this->wybierz('arduino.esp32_version', '3.3.7');

        self::assertSame('esp32:esp32', $this->installer()->pending()['esp32']['id']);
    }

    public function testBrakWyboruToBrakZmian(): void
    {
        self::assertSame([], $this->installer()->pending());
        self::assertFalse($this->installer()->shouldAutoInstall());
    }

    public function testWyborInnejWersjiCzekaNaInstalacje(): void
    {
        $this->wybierz('arduino.esp32_version', '3.3.12');
        $this->wybierz('arduino.esp8266_version', '3.1.2');

        $pending = $this->installer()->pending();

        self::assertSame(['esp32'], array_keys($pending), 'ta sama wersja co zainstalowana nie jest różnicą');
        self::assertSame('3.1.1', $pending['esp32']['installed']);
        self::assertTrue($this->installer()->shouldAutoInstall());
    }

    public function testPoBledzieBezAutomatycznegoPonawiania(): void
    {
        $this->wybierz('arduino.esp32_version', '3.3.12');
        $this->installer()->recordState('error', 'brak sieci', ['esp32' => '3.3.12']);

        self::assertFalse($this->installer()->shouldAutoInstall(), 'ten sam wybór po błędzie — tylko na żądanie z panelu');

        $this->wybierz('arduino.esp32_version', '3.0.7');
        self::assertTrue($this->installer()->shouldAutoInstall(), 'inny wybór — można próbować');
    }

    public function testPoGodzinieOdBleduPonowienie(): void
    {
        $this->wybierz('arduino.esp32_version', '3.3.12');
        $this->installer()->recordState('error', 'przerwane pobieranie', ['esp32' => '3.3.12']);
        // Nieudana instalacja może zostawić rdzeń nieużywalny — po pół godziny harmonogram próbuje jeszcze raz
        $this->connection->executeStatement(
            'UPDATE app_state SET data = ? WHERE name = ?',
            [(string) json_encode(['status' => 'error', 'message' => 'przerwane pobieranie', 'desired' => ['esp32' => '3.3.12'], 'at' => date('Y-m-d H:i:s', time() - 3600)]), 'arduino.install'],
        );
        $this->state->reset();

        self::assertTrue($this->installer()->shouldAutoInstall());
    }

    public function testNieprawidlowaWersjaNieTrafiaDoPowloki(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->installer()->install('esp32', 'esp32:esp32', '3.3.12; rm -rf /');
    }

    public function testNieudanaAktualizacjaKonczySieInstalacjaOdZera(): void
    {
        $cli = $this->createMock(ArduinoCli::class);
        $polecenia = [];
        $cli->method('shell')->willReturnCallback(function (string $command) use (&$polecenia): string {
            $polecenia[] = $command;
            if (count($polecenia) === 1) {
                // Tak kończy się aktualizacja rdzenia zainstalowanego w obrazie — rdzeń znika
                throw new \RuntimeException('Error during install: Cannot upgrade platform: esp32:esp32@3.1.1 is not managed by platform index');
            }

            return 'Platform esp32:esp32@3.3.7 installed';
        });
        $wywolania = 0;
        $cli->method('json')->willReturnCallback(function () use (&$wywolania): array {
            // Po nieudanej aktualizacji nie ma rdzenia, po instalacji od zera jest 3.3.7
            return ['platforms' => ++$wywolania === 1 ? [] : [['id' => 'esp32:esp32', 'installed_version' => '3.3.7']]];
        });

        (new CoreInstaller($this->settings, $this->state, $cli))->install('esp32', 'esp32:esp32', '3.3.7');

        self::assertCount(2, $polecenia);
        self::assertStringContainsString('core uninstall', $polecenia[1]);
        self::assertStringContainsString("core install 'esp32:esp32@3.3.7'", $polecenia[1]);
    }

    public function testGdyRdzenNadalSieNieZainstalowalToBlad(): void
    {
        $cli = $this->createMock(ArduinoCli::class);
        $cli->method('shell')->willReturn('');
        $cli->method('json')->willReturn(['platforms' => []]);

        $this->expectExceptionMessageMatches('/instalacja nie powiodła się/');
        (new CoreInstaller($this->settings, $this->state, $cli))->install('esp32', 'esp32:esp32', '3.3.7');
    }

    /**
     * Zapis ustawienia wprost do tabeli — SettingsProvider::set() używa składni MySQL (ON DUPLICATE KEY UPDATE).
     */
    private function wybierz(string $key, string $version): void
    {
        $this->connection->executeStatement('INSERT OR REPLACE INTO settings (name, value, encrypted, updated_at) VALUES (?, ?, 0, ?)', [$key, $version, '2026-09-22 00:00:00']);
        $this->settings->reset();
    }

    private function installer(): CoreInstaller
    {
        return new CoreInstaller($this->settings, $this->state, new ArduinoCli('ggb-test'));
    }
}
