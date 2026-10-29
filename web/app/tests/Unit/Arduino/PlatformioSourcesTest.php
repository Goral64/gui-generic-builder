<?php

declare(strict_types=1);

namespace Tests\Unit\Arduino;

use App\Arduino\PlatformCoreResolver;
use App\Arduino\PlatformioSources;
use App\State\StateStore;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class PlatformioSourcesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-platformio-' . uniqid();
        mkdir($this->dir . '/github/gg', 0o750, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testWersjeZPlikuStarejWersji(): void
    {
        file_put_contents($this->dir . '/github/gg/platformio.ini', <<<'INI'
            [env:esp8266]
            framework   = arduino
            platform = espressif8266@^4.2.1
            board = esp8285

            [env:esp32]
            platform = https://github.com/pioarduino/platform-espressif32/releases/download/55.03.37/platform-espressif32.zip
            framework = arduino
            ; platform_packages =
            ;     framework-arduinoespressif32 @ https://github.com/espressif/arduino-esp32.git#3.0.0
            INI);

        $sources = (new PlatformioSources($this->resolver(), $this->dir))->all();

        self::assertSame('główne', $sources['gg']['label']);
        self::assertSame('espressif8266@^4.2.1', $sources['gg']['esp8266']);
        self::assertSame('3.3.7', $sources['gg']['esp32core']);
    }

    public function testWersjaRdzeniaZNazwyWydania(): void
    {
        $url = 'https://github.com/pioarduino/platform-espressif32/releases/download/%s/platform-espressif32.zip';

        self::assertSame('3.3.12', PlatformioSources::coreFromPioarduino(sprintf($url, '55.03.312')));
        self::assertSame('3.3.7', PlatformioSources::coreFromPioarduino(sprintf($url, '55.03.37')));
        self::assertSame('3.3.8', PlatformioSources::coreFromPioarduino(sprintf($url, '55.03.38-1')), 'poprawka wydania nie zmienia wersji rdzenia');
        self::assertSame('3.1.3', PlatformioSources::coreFromPioarduino(sprintf($url, '53.03.13')));
        self::assertSame('', PlatformioSources::coreFromPioarduino('espressif32@6.9.0'), 'inna postać — bez zgadywania');
    }

    public function testWydaniePioarduinoZAdresu(): void
    {
        $url = 'https://github.com/pioarduino/platform-espressif32/releases/download/%s/platform-espressif32.zip';

        self::assertSame('55.03.312', PlatformioSources::pioarduinoRelease(sprintf($url, '55.03.312')));
        self::assertSame('55.03.38-1', PlatformioSources::pioarduinoRelease(sprintf($url, '55.03.38-1')));
        self::assertSame('', PlatformioSources::pioarduinoRelease('espressif32@6.9.0'));
    }

    public function testRdzenEsp8266ZZapamietanychWynikow(): void
    {
        file_put_contents($this->dir . '/github/gg/platformio.ini', "platform = espressif8266@^4.2.1\n");

        $sources = (new PlatformioSources($this->resolver(['espressif8266@^4.2.1' => '3.1.2']), $this->dir))->all();

        self::assertSame('3.1.2', $sources['gg']['esp8266core']);
    }

    public function testBrakPlikuIBrakKatalogu(): void
    {
        self::assertSame(['esp8266' => '', 'esp32' => '', 'esp32core' => ''], (new PlatformioSources($this->resolver(), $this->dir))->read($this->dir . '/nie-ma.ini'));
        self::assertSame([], (new PlatformioSources($this->resolver(), $this->dir . '/pusto'))->all());
    }

    /**
     * Wyniki odczytu platform — normalnie zapisuje je app:arduino:cores w app_state.
     *
     * @param array<string, string> $known
     */
    private function resolver(array $known = []): PlatformCoreResolver
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE app_state (name VARCHAR(64) PRIMARY KEY, data TEXT NOT NULL, updated_at DATETIME NOT NULL)');
        $state = new StateStore($connection, $this->dir);
        if ($known !== []) {
            $state->put(PlatformCoreResolver::STATE, $known);
        }

        return new PlatformCoreResolver($state);
    }
}
