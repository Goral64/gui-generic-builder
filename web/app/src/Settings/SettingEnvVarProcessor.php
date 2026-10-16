<?php

/**
 * GUI-Generic Builder
 * SettingEnvVarProcessor.php — procesor %env(setting:GRUPA_NAZWA)% dla konfiguracji Symfony
 * Przykład: '%env(setting:MAIL_DSN)%' zwraca wartość ustawienia mail.dsn.
 * @author Goral64
 */

namespace App\Settings;

use Closure;
use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;

final class SettingEnvVarProcessor implements EnvVarProcessorInterface
{
    public function __construct(
        private readonly SettingsProvider $settings,
    ) {}

    public function getEnv(string $prefix, string $name, Closure $getEnv): string
    {
        return $this->settings->get($this->settings->catalog()->keyFromEnvName($name));
    }

    public static function getProvidedTypes(): array
    {
        return ['setting' => 'string'];
    }
}
