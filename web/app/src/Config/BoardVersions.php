<?php
/**
 * GUI-Generic Builder
 * BoardVersions.php
 * @author Goral64
 * @create 18.02.2025 20:41
 */

namespace Config;

use arduino_cli\Core;

use function define;
use function getenv;

/**
 * BoardVersions
 */
final class BoardVersions
{
    public static function init(): void
    {
        $core = Core::fromFile();
        $boardVersion   = $core->getInstalled("esp8266") ?: (getenv('ESP8266_VERSION') ?: '');
        $board32Version = $core->getInstalled("esp32")   ?: (getenv('ESP32_VERSION')   ?: '');
        $arduinoVersion = $core->getInstalled("arduino") ?: (getenv('ARDUINO_VERSION') ?: '');
        define("BOARD_VERSION", $boardVersion);
        define("BOARD32_VERSION", $board32Version);
        define("ARDUINO_VERSION", $arduinoVersion);
        define("BOARD", "esp8266:esp8266:generic");
        define("BOARD_LABEL", "Generic ESP8266 Module");
        define("BOARD_FLASH_SIZE", "eesz=1M64");
        define("BOARD_FLASH_SIZE_LABEL", "1MB (FS:64KB OTA:~470KB)");
        define("GUI_DEF_FLAGS", [
            "ATOMIC_FS_UPDATE",
            "MIMETYPE_MINIMAL",
            'BEARSSL_SSL_BASIC',
            'NDEBUG',
            'FP_IN_IRON',
            'VTABLES_IN_FLASH',
            'PIO_FRAMEWORK_ARDUINO_ESPRESSIF_SDK22x_190703',
            'PIO_FRAMEWORK_ARDUINO_LWIP2_HIGHER_BANDWIDTH_LOW_FLASH',
        ]);
    }
}
