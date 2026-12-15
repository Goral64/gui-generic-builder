<?php

declare(strict_types=1);

namespace Tests\Unit\Platformio;

use App\Platformio\PlatformioCli;
use App\Platformio\SdkVariants;
use PHPUnit\Framework\TestCase;

/**
 * Warianty bibliotek ESP-IDF: kiedy zamówienie arduino-cli dostaje biblioteki wariantu, stan dla panelu,
 * uruchomienie przeglądu w tle.
 */
final class SdkVariantsTest extends TestCase
{
    private const KEY = '0123456789abcdef';

    private const INI = "[env:GUI-Generic-NX-ESP32S2]\ncustom_sdkconfig =\n    CONFIG_X=y\n";

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/sdk-variants-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/github/gg', 0o777, true);
        file_put_contents($this->dir . '/github/gg/platformio.ini', self::INI);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testGotowyWariantDlaArduinoCli(): void
    {
        $this->variant(['status' => 'ok']);

        self::assertSame(
            ['path' => $this->dir . '/sdk/' . self::KEY . '/packages/framework-arduinoespressif32-libs/esp32s2', 'chip' => 'esp32s2'],
            SdkVariants::arduinoLibraries($this->dir, $this->dir . '/github/gg', 'GUI-Generic-NX-ESP32S2', self::INI),
        );
    }

    public function testBezWariantuBibliotekiRdzenia(): void
    {
        self::assertNull($this->libraries(), 'brak status.json');
        $this->variant(['status' => 'building']);
        self::assertNull($this->libraries(), 'przebudowa trwa');
        $this->variant(['status' => 'ok']);
        self::assertNull(SdkVariants::arduinoLibraries($this->dir, $this->dir . '/github/gg', 'GUI-Generic-NX-ESP32C3', self::INI), 'inne środowisko');
    }

    public function testZmianaPlatformioIniOdPrzegladu(): void
    {
        $this->variant(['status' => 'ok']);

        self::assertNull(SdkVariants::arduinoLibraries($this->dir, $this->dir . '/github/gg', 'GUI-Generic-NX-ESP32S2', self::INI . "\n; zmiana\n"));
    }

    public function testWariantBezObslugiArduinoCli(): void
    {
        $this->variant(['status' => 'ok'], arduinoCli: false);

        self::assertNull($this->libraries());
    }

    public function testNiepoprawnyKluczNieTworzySciezki(): void
    {
        $this->variant(['status' => 'ok', 'key' => '../../etc']);

        self::assertNull($this->libraries());
    }

    public function testStanDlaPanelu(): void
    {
        $this->variant(['status' => 'error', 'message' => 'kompilacja nieudana', 'size_mb' => 'x']);
        $status = (new SdkVariants($this->createStub(PlatformioCli::class), $this->dir))->status();

        self::assertFalse($status['running']);
        self::assertSame('error', $status['sources']['gg']['GUI-Generic-NX-ESP32S2']['status']);
        self::assertSame('kompilacja nieudana', $status['sources']['gg']['GUI-Generic-NX-ESP32S2']['message']);
        self::assertSame(0, $status['sources']['gg']['GUI-Generic-NX-ESP32S2']['size_mb']);
    }

    public function testPrzegladWTleDlaWszystkichZrodel(): void
    {
        $cli = $this->createMock(PlatformioCli::class);
        $cli->expects(self::once())->method('detached')->with(self::callback(function (string $command): bool {
            self::assertStringStartsWith("python3 /ggb/ggb_sdk.py sync --root '{$this->dir}/sdk' --source 'gg={$this->dir}/github/gg'", $command);
            self::assertStringContainsString("--source 'gg-fork-test={$this->dir}/github/gg-fork-test'", $command);
            self::assertStringEndsWith(" > '{$this->dir}/sdk.log' 2>&1", $command);

            return true;
        }));

        (new SdkVariants($cli, $this->dir))->start();
    }

    /**
     * @return array{path: string, chip: string}|null
     */
    private function libraries(): ?array
    {
        return SdkVariants::arduinoLibraries($this->dir, $this->dir . '/github/gg', 'GUI-Generic-NX-ESP32S2', self::INI);
    }

    /**
     * @param array<string, mixed> $result
     */
    private function variant(array $result, bool $arduinoCli = true): void
    {
        $variant = $this->dir . '/sdk/' . self::KEY;
        @mkdir($variant . '/packages/framework-arduinoespressif32-libs/esp32s2', 0o777, true);
        file_put_contents($variant . '/ggb-variant.json', json_encode(['key' => self::KEY, 'arduino_cli' => $arduinoCli]));
        file_put_contents($this->dir . '/sdk/status.json', json_encode([
            'running' => false,
            'at' => '2026-12-15 20:00:00',
            'sources' => ['gg' => [
                'ini_sha1' => sha1(self::INI),
                'environments' => ['GUI-Generic-NX-ESP32S2' => $result + ['key' => self::KEY, 'chip' => 'esp32s2', 'at' => '2026-12-15 20:00:00', 'message' => '']],
            ]],
        ]));
    }
}
