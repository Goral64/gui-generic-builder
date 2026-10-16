<?php

/**
 * GUI-Generic Builder
 * MonitoringSettings.php — monitoring pracy buildera (historia kompilacji i aktualizacji)
 * @author Goral64
 */

namespace App\Settings\Section;

use App\Settings\SettingDefinition;
use App\Settings\SettingsSectionInterface;
use App\Settings\SettingType;

final class MonitoringSettings implements SettingsSectionInterface
{
    public function getGroup(): string
    {
        return 'monitoring';
    }

    public function getPosition(): int
    {
        return 55;
    }

    public function getLabel(): string
    {
        return 'Monitoring';
    }

    public function getDefinitions(): array
    {
        return [
            new SettingDefinition(
                'monitoring.keep_days',
                'Okres przechowywania historii [dni]',
                SettingType::Integer,
                '90',
                min: 7,
                max: 3650,
                help: 'Starsze wpisy historii kompilacji są usuwane przez zadanie „Czyszczenie historii monitoringu”.',
            ),
        ];
    }
}
