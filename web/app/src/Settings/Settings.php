<?php

/**
 * GUI-Generic Builder
 * Settings.php — statyczny dostęp do ustawień dla kodu bez wstrzykiwania zależności (Config\*, arduino_cli\*)
 * Dostawcę ustawia App\Legacy\LegacyBootstrap przy starcie kernela.
 * @author Goral64
 */

namespace App\Settings;

final class Settings
{
    private static ?SettingsProvider $provider = null;

    public static function setProvider(SettingsProvider $provider): void
    {
        self::$provider = $provider;
    }

    public static function provider(): SettingsProvider
    {
        return self::$provider ?? throw new \LogicException('Ustawienia nie zostały zainicjalizowane (LegacyBootstrap)');
    }

    public static function get(string $key): string
    {
        return self::provider()->get($key);
    }

    public static function getInt(string $key): int
    {
        return self::provider()->getInt($key);
    }

    public static function getBool(string $key): bool
    {
        return self::provider()->getBool($key);
    }
}
