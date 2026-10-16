<?php

namespace Config;

use function define;
use function defined;
use function dirname;
use function getenv;

use const ARDUINO_DATA_DIR;
use const BOARD32_VERSION;
use const CODE_DIR;
use const DATA_DIR;
use const ESP32_BOOTAPP0;
use const ESP32_PARTITIONS_DIR;
use const ESP32_TOOLS_DIR;
use const INSTALL_DIR;
use const SRC_DIR;

final class Paths
{
    private static ?string $dataDir = null;
    public static function initDataDir(): void
    {
        $installDir = dirname(__DIR__, 2);
        if(!defined('INSTALL_DIR'))
        {
            define("INSTALL_DIR", $installDir);
        }
        if(!defined('DATA_DIR')) {
            define('DATA_DIR', "" . (getenv('DATA_DIR') ?: dirname(__DIR__, 3) . '/app_data'));
        }
        self::$dataDir = DATA_DIR;
    }
    public static function initArduino(): void
    {
        define("ARDUINO_DATA_DIR", getenv('ARDUINO_DATA_DIR') ?: '/root/.arduino15');
        define("ESP32_BOOTLOADER", "bootloader");
        define("ESP32_BOOTAPP0", "boot_app0");
        define("ESP32_TOOLS_DIR",
            ARDUINO_DATA_DIR . "/packages/esp32/hardware/esp32/" . BOARD32_VERSION . "/tools"
        );
        define("ESP32_PARTITIONS_DIR", ESP32_TOOLS_DIR . "/partitions");
        define("ESP32_BOOTAPP0_FILE", ESP32_PARTITIONS_DIR . "/" . ESP32_BOOTAPP0 . ".bin");
    }

    public static function initOther(): void
    {
        define("SRC_DIR", INSTALL_DIR . "/src");
        define("LANG_DIR", SRC_DIR . "/language");
        define("CODE_DIR", DATA_DIR . "/code");
        define("GUI_GENERIC_LIBS", CODE_DIR . "/lib");
        define("GUI_GENERIC", CODE_DIR . "/GUI-Generic");
    }
    public static function getDataDir(): string
    {
        if(self::$dataDir === null) {
            self::initDataDir();
        }
        return self::$dataDir;
    }
}
