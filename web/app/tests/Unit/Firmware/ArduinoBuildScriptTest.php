<?php

declare(strict_types=1);

namespace Tests\Unit\Firmware;

use App\Firmware\ArduinoBuildScript;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Skrypt kolejki dla arduino-cli: polecenie kompilacji, znaczniki czytane po kompilacji, sprzątanie.
 * Stałe globalne starego kodu (katalogi) — każdy test w osobnym procesie.
 */
final class ArduinoBuildScriptTest extends TestCase
{
    private const HASH = 'bv6.1_gv26.09.23_pl_bdc3f884fcd5839567b465727f51eecb';

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPolecenieKompilacjiIZnaczniki(): void
    {
        $this->defineLegacyConstants();
        $script = $this->script()->render();

        self::assertStringStartsWith("#!/bin/bash\n[ -f /app_data/" . self::HASH . '.sh ] && mv ', $script);
        self::assertStringContainsString("ZRODLA_COMMIT=0123abc\nZRODLA=/app_data/code/zrodla_" . self::HASH . "\n", $script);
        self::assertStringContainsString('[ -d "${ZRODLA}/src" ] || ZRODLA=/app_data/github/gg', $script);
        self::assertStringContainsString(
            'arduino-cli compile --no-color --quiet --clean -e --jobs ${JOBS} --library "${ZRODLA}/lib/SuplaDevice" '
            . '--libraries "/app_data/code/GUI-Generic_' . self::HASH . '/libraries" -b esp8266:esp8266:generic:eesz=1M64,xtal=160,ssl=basic'
            . ' --build-property "build.extra_flags=-DESP8266" --output-dir /app_data/bv6.1/gv26.09.23/pl/bdc3f884fcd5839567b465727f51eecb . > status.log 2>error.log',
            $script,
        );
        self::assertStringContainsString("JOBS=4\narduino-cli compile", $script);
        self::assertStringContainsString("echo BOARD esp8266:esp8266:generic:eesz=1M64,xtal=160\necho BOARD_NAME Gosund\n", $script);
        self::assertStringContainsString('echo OPTIONS  -DSUPLA_RELAY', $script);
        self::assertStringContainsString('echo "GUID: bdc3f884-fcd5-8395-67b4-65727f51eecb" > status.log', $script);
        self::assertSame(2, substr_count($script, "echo xxxxxxxxxxxxxxxxxx\n"), 'znaczniki początku i końca wyniku');
        self::assertStringEndsWith(
            'rm -rf /app_data/code/GUI-Generic_' . self::HASH . ' /app_data/code/zrodla_' . self::HASH
            . "\nchmod -R 777 /app_data/bv6.1/gv26.09.23\necho xxxxxxxxxxxxxxxxxx\n",
            $script,
        );
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTrybTestowyCzysciKatalogWersjiADefinicjaJsonTrafiaDoDziennika(): void
    {
        $this->defineLegacyConstants();

        self::assertStringNotContainsString("\nrm -rf /app_data/bv6.1/gv26.09.23/pl/bdc3f884fcd5839567b465727f51eecb\n", $this->script()->render());
        self::assertStringContainsString(
            "\nrm -rf /app_data/bv6.1/gv26.09.23/pl/bdc3f884fcd5839567b465727f51eecb\n",
            $this->script(testMode: true)->render(),
        );

        $json = '{"NAME":"Gosund","GPIO":[56,255]}';
        self::assertStringContainsString("echo 'JSON definition:' >> status.log\n\t    echo '{$json}' >> status.log", $this->script(jsonDefinition: $json)->render());
        self::assertStringNotContainsString('JSON definition:', $this->script(jsonDefinition: '')->render());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testBibliotekiWariantuPrzyTejSamejWersjiEspIdf(): void
    {
        $this->defineLegacyConstants();
        self::assertStringNotContainsString('SDK_', $this->script()->render(), 'bez wariantu skrypt jak dotąd');

        $libraries = '/app_data/sdk/0123456789abcdef/packages/framework-arduinoespressif32-libs/esp32s2';
        $script = $this->script(sdkLibraries: $libraries)->render();
        self::assertStringContainsString("SDK_IDF=$(grep '^esp-idf:' '{$libraries}/versions.txt' 2>/dev/null)", $script);
        self::assertStringContainsString(
            'grep -qxF "${SDK_IDF}" \'/root/.arduino15/packages/esp32/tools/esp32s2-libs/3.3.12/versions.txt\' 2>/dev/null; then',
            $script,
        );
        self::assertStringContainsString("\tSDK_PROPERTY='--build-property compiler.sdk.path={$libraries}'\n", $script);
        self::assertStringContainsString('-b esp8266:esp8266:generic:eesz=1M64,xtal=160,ssl=basic --build-property "build.extra_flags=-DESP8266" ${SDK_PROPERTY} --output-dir', $script);

        $file = tempnam(sys_get_temp_dir(), 'ardu');
        file_put_contents($file, $script);
        exec('bash -n ' . escapeshellarg($file) . ' 2>&1', $output, $code);
        unlink($file);
        self::assertSame(0, $code, implode("\n", $output));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNazwaPlytkiZNawiasamiNiePsujeSkladni(): void
    {
        $this->defineLegacyConstants();
        $script = $this->script(
            jsonDefinition: '{"NAME":"Sonoff TX T3 (3 channels) $(touch /tmp/x) it\'s","GPIO":[17,255]}',
            boardName: 'Sonoff TX T3 (3 channels)',
        )->render();

        self::assertStringContainsString("echo BOARD_NAME 'Sonoff TX T3 (3 channels)'\n", $script);
        $file = tempnam(sys_get_temp_dir(), 'ardu');
        file_put_contents($file, $script);
        exec('bash -n ' . escapeshellarg($file) . ' 2>&1', $output, $code);
        unlink($file);
        self::assertSame(0, $code, implode("\n", $output));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testBezBibliotekNieMaOpcjiLibrary(): void
    {
        $this->defineLegacyConstants();

        self::assertStringNotContainsString('--library ', $this->script(libraries: '')->render());
    }

    private function script(
        bool $testMode = false,
        string $jsonDefinition = '""',
        string $libraries = '${ZRODLA}/lib/SuplaDevice',
        string $boardName = 'Gosund',
        string $sdkLibraries = '',
    ): ArduinoBuildScript
    {
        $arguments = [
            'script' => '/app_data/' . self::HASH . '.sh',
            'output' => '/app_data/bv6.1/gv26.09.23/pl/bdc3f884fcd5839567b465727f51eecb',
            'hash' => self::HASH,
            'snapshot' => '/app_data/code/zrodla_' . self::HASH,
            'sourceDir' => '/app_data/github/gg',
            'commit' => '0123abc',
            'testMode' => $testMode,
            'libraries' => $libraries,
            'partitionsCopy' => '',
            'fqbn' => 'esp8266:esp8266:generic:eesz=1M64,xtal=160,ssl=basic',
            'properties' => ' --build-property "build.extra_flags=-DESP8266"',
            'flags' => ' -DSUPLA_RELAY',
            'board' => 'esp8266:esp8266:generic:eesz=1M64,xtal=160',
            'boardName' => $boardName,
            'jsonBoard' => '',
            'jsonDefinition' => $jsonDefinition,
            'guid' => 'bdc3f884-fcd5-8395-67b4-65727f51eecb',
            'esptoolDir' => '',
            'chip' => 'esp8266',
            'flashSize' => '4MB',
            'bootloaderOffset' => '0x0',
            'jobs' => 'JOBS=4',
        ];
        if ($sdkLibraries !== '') {
            $arguments['sdkLibraries'] = $sdkLibraries;
            $arguments['coreLibraries'] = '/root/.arduino15/packages/esp32/tools/esp32s2-libs/3.3.12/versions.txt';
        }
        return new ArduinoBuildScript(...$arguments);
    }

    private function defineLegacyConstants(): void
    {
        \define('DATA_DIR', '/app_data');
        \define('CODE_DIR', '/app_data/code');
        \define('GUI_GENERIC', '/app_data/code/GUI-Generic');
        \define('ARDUINO_DATA_DIR', '/root/.arduino15');
        \define('ESP32_BOOTAPP0', 'boot_app0');
        \define('ESP32_BOOTAPP0_FILE', '/root/.arduino15/boot_app0.bin');
    }
}
