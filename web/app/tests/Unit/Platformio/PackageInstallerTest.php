<?php

declare(strict_types=1);

namespace Tests\Unit\Platformio;

use App\Platformio\PackageInstaller;
use App\Platformio\PlatformioCli;
use App\State\StateStore;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class PackageInstallerTest extends TestCase
{
    private string $dataDir;

    private StateStore $state;

    private Connection $connection;

    /** @var list<string> polecenia przekazane do kontenera */
    private array $commands = [];

    private bool $fail = false;

    protected function setUp(): void
    {
        $this->dataDir = sys_get_temp_dir() . '/ggb-pio-' . uniqid();
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE app_state (name VARCHAR(64) PRIMARY KEY, data TEXT NOT NULL, updated_at DATETIME NOT NULL)');
        $this->state = new StateStore($this->connection, $this->dataDir);
        $this->commands = [];
        $this->fail = false;
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dataDir));
    }

    public function testInstalacjaRazNaTenSamPlik(): void
    {
        $this->zrodla('gg', "platform = espressif8266\n");
        $this->zrodla('gg-test', "platform = espressif8266\n");
        $this->zrodla('gg-fork-test', "platform = espressif32\n");

        $results = $this->installer()->install();

        self::assertSame(['gg', 'gg-test', 'gg-fork-test'], array_keys($results));
        self::assertCount(2, $this->instalacje(), 'ten sam platformio.ini w dwóch trybach — jedna instalacja');
        self::assertSame(['espressif32' => ['55.3.312']], $this->state->get(PackageInstaller::PLATFORMS));
    }

    public function testBezZmianNicNieRobi(): void
    {
        $this->zrodla('gg', "platform = espressif8266\n");
        $this->installer()->install();
        $this->commands = [];

        self::assertSame([], $this->installer()->install());
        self::assertSame([], $this->commands, 'bez zmian w platformio.ini — żadnego wywołania PlatformIO');

        $this->zrodla('gg', "platform = espressif8266@4.2.1\n");
        self::assertSame(['gg'], array_keys($this->installer()->install()));
    }

    public function testWersjaPlatformioPoInstalacjiAlboGdyJejBrak(): void
    {
        $this->zrodla('gg', "platform = espressif8266\n");
        $this->installer()->install();
        self::assertSame('6.2.0', $this->installer()->coreVersion());

        $this->state->put(PackageInstaller::CORE, ['version' => '']);
        $this->commands = [];
        $this->installer()->install();
        self::assertSame(['pio --version'], $this->commands, 'bez zmian w platformio.ini — tylko odczyt brakującej wersji');
        self::assertSame('6.2.0', $this->installer()->coreVersion());
    }

    public function testWersjeRdzeniArduinoZPakietow(): void
    {
        $this->zrodla('gg', "platform = espressif8266\n");
        $this->installer()->install();

        self::assertSame(['esp8266' => ['3.1.2'], 'esp32' => ['3.3.12', '3.1.1']], $this->installer()->frameworkVersions());
    }

    public function testWersjeRdzeniDoczytywaneGdyBrakWStanie(): void
    {
        $this->zrodla('gg', "platform = espressif8266\n");
        $this->installer()->install();
        $this->connection->executeStatement('DELETE FROM app_state WHERE name = ?', [PackageInstaller::FRAMEWORKS]);
        $this->state->reset();
        $this->commands = [];

        self::assertSame([], $this->installer()->install());
        self::assertCount(2, $this->commands, 'bez zmian w platformio.ini — tylko odczyt wersji rdzeni');
        self::assertSame(['3.1.2'], $this->installer()->frameworkVersions()['esp8266']);
    }

    public function testWersjaRdzeniaZWersjiPakietu(): void
    {
        self::assertSame('3.1.2', PackageInstaller::coreFromPackage('3.30102.0'));
        self::assertSame('3.0.2', PackageInstaller::coreFromPackage('3.30002.0'));
        self::assertSame('3.3.12', PackageInstaller::coreFromPackage('3.3.12'));
        self::assertSame('3.20017.241212+sha.dcc1105b', PackageInstaller::coreFromPackage('3.20017.241212+sha.dcc1105b'));
    }

    public function testBladPonawiaPrzyKolejnymUruchomieniu(): void
    {
        $this->zrodla('gg', "platform = espressif8266\n");
        $this->fail = true;

        $results = $this->installer()->install();
        self::assertSame('error', $results['gg']['status']);
        self::assertStringContainsString('brak sieci', $results['gg']['message']);

        $this->fail = false;
        self::assertSame('ok', $this->installer()->install()['gg']['status'] ?? null, 'po błędzie — kolejna próba');
    }

    public function testInstalacjaNaKopiiPlikuPozaZrodlami(): void
    {
        $this->zrodla('gg', "platform = espressif8266\n");
        $this->installer()->install();

        $command = $this->instalacje()[0];
        self::assertStringContainsString('mktemp -d', $command);
        self::assertStringContainsString("cp '" . $this->dataDir . "/github/gg/platformio.ini'", $command);
        self::assertStringContainsString('pio pkg install', $command);
    }

    private function zrodla(string $source, string $ini): void
    {
        @mkdir($this->dataDir . '/github/' . $source, 0777, true);
        file_put_contents($this->dataDir . '/github/' . $source . '/platformio.ini', $ini);
    }

    /**
     * @return list<string>
     */
    private function instalacje(): array
    {
        return array_values(array_filter($this->commands, static fn(string $c): bool => str_contains($c, 'pio pkg install')));
    }

    private function installer(): PackageInstaller
    {
        $cli = new class ($this) extends PlatformioCli {
            public function __construct(private readonly PackageInstallerTest $test)
            {
                parent::__construct('test');
            }

            public function shell(string $command, int $timeout = 600): string
            {
                return $this->test->wywolanie($command);
            }
        };

        return new PackageInstaller($cli, $this->state, $this->dataDir);
    }

    /**
     * Odpowiedź atrapy kontenera platformio.
     */
    public function wywolanie(string $command): string
    {
        $this->commands[] = $command;
        if ($command === 'pio --version') {
            return "PlatformIO Core, version 6.2.0\n";
        }
        if (str_contains($command, 'framework-arduinoespressif8266')) {
            return "3.30102.0\n";
        }
        if (str_contains($command, 'framework-arduinoespressif32')) {
            return "3.3.12\n3.1.1\n3.3.12\n";
        }
        if (str_contains($command, 'pio platform list')) {
            return '[{"name": "espressif32", "version": "55.3.312"}]';
        }
        if ($this->fail) {
            throw new \RuntimeException('docker exec test_platformio: brak sieci');
        }

        return 'ok';
    }
}
