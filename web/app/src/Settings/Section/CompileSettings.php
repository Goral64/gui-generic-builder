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
                'compile.jobs',
                'Procesy kompilatora na jedną kompilację',
                SettingType::Integer,
                '0',
                min: 0,
                max: 64,
                help: 'Ile procesów kompilatora (cc1plus) uruchamia jedna kompilacja (arduino-cli --jobs, pio run -j). '
                    . '0: liczba rdzeni podzielona przez wspólny limit kompilacji — przy pełnej kolejce procesor jest '
                    . 'wykorzystany w całości, a nie przeciążony (wcześniej każda kompilacja brała wszystkie rdzenie). '
                    . 'Łącznie na serwerze: wspólny limit kompilacji × ta wartość. Nie zmienia firmware.',
            ),
            new SettingDefinition(
                'compile.max_total',
                'Wspólny limit kompilacji na serwerze',
                SettingType::Integer,
                '5',
                min: 1,
                max: 20,
                help: 'Najwyżej tyle kompilacji naraz łącznie z innymi builderami na tym samym serwerze (np. stara i nowa '
                    . 'wersja), które korzystają z tego samego katalogu miejsc kompilacji. Limit równoległych kompilacji '
                    . 'tego buildera obowiązuje dalej.',
            ),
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
