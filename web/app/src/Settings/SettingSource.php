<?php

/**
 * GUI-Generic Builder
 * SettingSource.php — źródło, z którego pochodzi bieżąca wartość ustawienia
 * @author Goral64
 */

namespace App\Settings;

enum SettingSource: string
{
    case Database = 'database';
    case Environment = 'environment';
    case Default = 'default';

    public function label(): string
    {
        return match ($this) {
            self::Database => 'baza danych',
            self::Environment => 'zmienna środowiskowa',
            self::Default => 'wartość domyślna',
        };
    }
}
