<?php

/**
 * GUI-Generic Builder
 * CompileSettings.php — parametry kompilacji
 * @author Goral64
 */

namespace App\Settings\Section;

use App\Settings\SettingDefinition;
use App\Settings\SettingsSectionInterface;
use App\Settings\SettingType;

final class CompileSettings implements SettingsSectionInterface
{
    public function getGroup(): string
    {
        return 'compile';
    }

    public function getPosition(): int
    {
        return 30;
    }

    public function getLabel(): string
    {
        return 'Kompilacja';
    }

    public function getDefinitions(): array
    {
        return [
            new SettingDefinition('compile.timeout', 'Limit czasu kompilacji [s]', SettingType::Integer, '240', min: 60, max: 1800),
            new SettingDefinition('compile.timeout_test', 'Limit czasu kompilacji w trybie /test [s]', SettingType::Integer, '300', min: 60, max: 1800),
            new SettingDefinition('compile.timeout_esp32_extra', 'Dodatkowy czas dla ESP32 [s]', SettingType::Integer, '60', min: 0, max: 600),
            new SettingDefinition('compile.max_parallel', 'Maksymalna liczba równoległych kompilacji', SettingType::Integer, '5', min: 1, max: 20),
            new SettingDefinition(
                'compile.sketch_cleanup_minutes',
                'Wiek usuwanych katalogów tymczasowych szkiców [min]',
                SettingType::Integer,
                '60',
                min: 10,
                max: 1440,
            ),
        ];
    }
}
