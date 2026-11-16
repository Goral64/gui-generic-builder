<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use App\State\StateStore;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Stałe globalne starego kodu (DATA_DIR, BOARD) — każdy test w osobnym procesie.
 */
final class FlashSizesTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRozmiarPamieciMusiPasowacDoPlytki(): void
    {
        $flashSizes = $this->flashSizes();

        self::assertTrue($flashSizes->validForBoard('eesz=1M64', 'esp8266:esp8266:generic'));
        self::assertTrue($flashSizes->validForBoard('PartitionScheme=min_spiffs', 'esp32:esp32:d32'));
        // Para z innego układu dawała błędne FQBN i błąd kompilacji „invalid option 'eesz'”
        self::assertFalse($flashSizes->validForBoard('eesz=1M64', 'esp32:esp32:d32'));
        self::assertFalse($flashSizes->validForBoard('PartitionScheme=min_spiffs', 'esp8266:esp8266:generic'));
        self::assertFalse($flashSizes->validForBoard('eesz=1M64', 'esp32:esp32:nieznana'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testListaDozwolonychRozmiarowBezPlytki(): void
    {
        $flashSizes = $this->flashSizes();

        self::assertTrue($flashSizes->validFlashSize('eesz=1M64'));
        self::assertFalse($flashSizes->validFlashSize('eesz=16M14M'));
    }

    private function flashSizes(): \App\Firmware\FlashSizes
    {
        $dir = sys_get_temp_dir() . '/ggb-flash-' . uniqid();
        mkdir($dir, 0o750, true);
        $catalog = [
            'Generic ESP8266 Module' => ['id' => 'esp8266:esp8266:generic', 'details' => ['config_options' => [
                ['option' => 'eesz', 'values' => [
                    ['value' => '1M64', 'value_label' => '1MB (FS:64KB OTA:~470KB)'],
                    ['value' => '2M64', 'value_label' => '2MB (FS:64KB OTA:~1019KB)'],
                ]],
            ]]],
            'LOLIN D32' => ['id' => 'esp32:esp32:d32', 'details' => ['config_options' => [
                ['option' => 'PartitionScheme', 'values' => [
                    ['value' => 'min_spiffs', 'value_label' => 'Minimal SPIFFS'],
                    ['value' => 'huge_app', 'value_label' => 'Huge APP'],
                ]],
            ]]],
        ];
        // Katalog płytek bez builder.json (Options) — dotychczasowe płytki, rozmiary pamięci domyślne
        \arduino_cli\BoardCatalog::setCurrent(new \arduino_cli\BoardCatalog($catalog, \arduino_cli\BoardDeclarations::LEGACY));
        \define('DATA_DIR', $dir);
        \define('BOARD', 'esp8266:esp8266:generic');
        \define('BOARD_FLASH_SIZE', 'eesz=1M64');
        StateStore::setShared(new StateStore(null, $dir));

        return new \App\Firmware\FlashSizes();
    }
}
