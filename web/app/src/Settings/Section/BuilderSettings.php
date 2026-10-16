<?php

/**
 * GUI-Generic Builder
 * BuilderSettings.php — ustawienia ogólne buildera
 * @author Goral64
 */

namespace App\Settings\Section;

use App\Settings\SettingDefinition;
use App\Settings\SettingsSectionInterface;
use App\Settings\SettingType;

final class BuilderSettings implements SettingsSectionInterface
{
    public function getGroup(): string
    {
        return 'builder';
    }

    public function getPosition(): int
    {
        return 20;
    }

    public function getLabel(): string
    {
        return 'Builder';
    }

    public function getDefinitions(): array
    {
        return [
            new SettingDefinition(
                'builder.maintenance',
                'Przerwa techniczna',
                SettingType::Boolean,
                '0',
                help: 'Wyłącza stronę główną i /test; panel administracyjny pozostaje dostępny.',
            ),
        ];
    }
}
