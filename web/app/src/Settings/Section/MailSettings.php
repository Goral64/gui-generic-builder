<?php

/**
 * GUI-Generic Builder
 * MailSettings.php — poczta i odbiorcy powiadomień
 * @author Goral64
 */

namespace App\Settings\Section;

use App\Settings\SettingDefinition;
use App\Settings\SettingsSectionInterface;
use App\Settings\SettingType;

final class MailSettings implements SettingsSectionInterface
{
    public function getGroup(): string
    {
        return 'mail';
    }

    public function getPosition(): int
    {
        return 40;
    }

    public function getLabel(): string
    {
        return 'Poczta';
    }

    public function getDefinitions(): array
    {
        return [
            new SettingDefinition('mail.dsn', 'Serwer SMTP (DSN)', SettingType::Dsn, 'null://null', secret: true, envVar: 'MAILER_DSN'),
            new SettingDefinition('mail.from', 'Nadawca', SettingType::Email, envVar: 'MAILER_FROM'),
            new SettingDefinition(
                'mail.instance_name',
                'Nazwa instalacji w temacie maili',
                help: 'Np. „GGB produkcja”, „GGB test (nowa)”. Trafia na początek tematu w nawiasach kwadratowych. Puste = nazwa projektu Docker Compose.',
            ),
            new SettingDefinition(
                'mail.to',
                'Odbiorcy powiadomień o błędach kompilacji',
                SettingType::EmailList,
                envVar: 'MAILER_TO',
                help: 'Adresy oddzielone przecinkami.',
            ),
            new SettingDefinition(
                'mail.admin',
                'Odbiorcy powiadomień administracyjnych',
                SettingType::EmailList,
                help: 'Adresy oddzielone przecinkami. Puste = powiadomienia administracyjne wyłączone.',
            ),
        ];
    }
}
