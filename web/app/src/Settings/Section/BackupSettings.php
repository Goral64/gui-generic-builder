<?php

/**
 * GUI-Generic Builder
 * BackupSettings.php — kopie zapasowe bazy danych i plików konfiguracyjnych
 * @author Goral64
 */

namespace App\Settings\Section;

use App\Settings\SettingDefinition;
use App\Settings\SettingsSectionInterface;
use App\Settings\SettingType;

final class BackupSettings implements SettingsSectionInterface
{
    public function getGroup(): string
    {
        return 'backup';
    }

    public function getPosition(): int
    {
        return 50;
    }

    public function getLabel(): string
    {
        return 'Kopie zapasowe';
    }

    public function getDefinitions(): array
    {
        return [
            new SettingDefinition(
                'backup.keep_days',
                'Okres przechowywania kopii [dni]',
                SettingType::Integer,
                '14',
                min: 1,
                max: 365,
                help: 'Starsze kopie utworzone przez builder są usuwane. Pliki o innych nazwach pozostają nietknięte.',
            ),
            new SettingDefinition(
                'backup.include_env',
                'Dołączaj pliki .env do kopii',
                SettingType::Boolean,
                '1',
                help: 'W .env jest SETTINGS_ENCRYPTION_KEY — bez niego sekretów ze zrzutu bazy nie da się odszyfrować.',
            ),
        ];
    }
}
