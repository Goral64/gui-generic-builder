<?php

/**
 * GUI-Generic Builder
 * SettingType.php — typy wartości ustawień runtime
 * @author Goral64
 */

namespace App\Settings;

enum SettingType: string
{
    case Text = 'text';
    case Url = 'url';
    case Email = 'email';
    case EmailList = 'email_list';
    case Integer = 'integer';
    case Boolean = 'boolean';
    case Cron = 'cron';
    case Branch = 'branch';
    case Dsn = 'dsn';
}
