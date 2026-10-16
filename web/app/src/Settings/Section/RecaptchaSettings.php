<?php

/**
 * GUI-Generic Builder
 * RecaptchaSettings.php — klucze Google reCAPTCHA
 * @author Goral64
 */

namespace App\Settings\Section;

use App\Settings\SettingDefinition;
use App\Settings\SettingsSectionInterface;
use App\Settings\SettingType;

final class RecaptchaSettings implements SettingsSectionInterface
{
    public function getGroup(): string
    {
        return 'recaptcha';
    }

    public function getPosition(): int
    {
        return 50;
    }

    public function getLabel(): string
    {
        return 'reCAPTCHA';
    }

    public function getDefinitions(): array
    {
        return [
            new SettingDefinition(
                'recaptcha.enabled',
                'Włącz ochronę reCAPTCHA',
                SettingType::Boolean,
                '1',
                help: 'Odznaczenie wyłącza weryfikację bez kasowania kluczy. Ochrona działa tylko, gdy ustawiono oba klucze.',
            ),
            new SettingDefinition(
                'recaptcha.site_key',
                'Klucz witryny',
                envVar: 'RECAPTCHA_SITE_KEY',
                help: 'Puste = ochrona nieaktywna, niezależnie od przełącznika.',
            ),
            new SettingDefinition(
                'recaptcha.secret',
                'Klucz tajny',
                secret: true,
                envVar: 'RECAPTCHA_SECRET',
                help: 'Puste = ochrona nieaktywna, niezależnie od przełącznika.',
            ),
        ];
    }
}
