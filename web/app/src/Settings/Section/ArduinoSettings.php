<?php

/**
 * GUI-Generic Builder
 * ArduinoSettings.php — wybrane wersje rdzeni Arduino (instaluje je scheduler, wybór na stronie „Rdzenie Arduino”)
 * @author Goral64
 */

namespace App\Settings\Section;

use App\Settings\SettingDefinition;
use App\Settings\SettingsSectionInterface;
use App\Settings\SettingType;

final class ArduinoSettings implements SettingsSectionInterface
{
    private const VERSION_PATTERN = '/^(\d+\.\d+\.\d+)?$/';

    private const HELP = 'Wybór na stronie „Rdzenie Arduino”. Puste = wersja zainstalowana bez zmian (na start z obrazu, .env).';

    public function getGroup(): string
    {
        return 'arduino';
    }

    public function getPosition(): int
    {
        return 35;
    }

    public function getLabel(): string
    {
        return 'Rdzenie Arduino';
    }

    public function getDefinitions(): array
    {
        return [
            new SettingDefinition('arduino.cli_version', 'Wersja arduino-cli', pattern: self::VERSION_PATTERN, help: self::HELP),
            new SettingDefinition('arduino.esp8266_version', 'Wersja rdzenia ESP8266', pattern: self::VERSION_PATTERN, help: self::HELP),
            new SettingDefinition('arduino.esp32_version', 'Wersja rdzenia ESP32', pattern: self::VERSION_PATTERN, help: self::HELP),
        ];
    }
}
