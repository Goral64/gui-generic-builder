<?php

/**
 * GUI-Generic Builder
 * LegacyBootstrap.php — inicjalizacja starego kodu (stałe globalne Config\*, arduino_cli\*)
 *
 * Wcześniej wykonywana przez src/config.php z autoloadera composera.
 * Teraz uruchamiana raz na proces z App\Kernel::boot() — przed zbudowaniem kontenera,
 * bo Symfony w trybie debug odczytuje stałe klas usług już podczas kompilacji.
 *
 * @author Goral64
 */

namespace App\Legacy;

use App\Panel\Panel;
use App\Settings\Settings;
use App\Settings\SettingsProvider;
use App\Settings\StandaloneSettingsFactory;
use App\State\SourceVersionStore;
use App\State\StateStore;
use arduino_cli\JsonBoardDefines;
use arduino_cli\Translate;
use Config\BoardVersions;
use Config\Environment;
use Config\ErrorHandler;
use Config\Languages;
use Config\Maintenance;
use Config\Paths;
use Config\Version;

use function define;
use function defined;
use function is_string;
use function str_starts_with;

use const PHP_SAPI;

final class LegacyBootstrap
{
    private static bool $initialized = false;

    public static function run(SettingsProvider $settings): void
    {
        if (self::$initialized) {
            return;
        }
        self::$initialized = true;

        Settings::setProvider($settings);

        // Stała globalna używana przez stary kod; tryb /test ustawia ją wcześniej (public/test.php)
        if (!defined('BASEURL')) {
            define('BASEURL', '/');
        }

        Languages::switchIfNecessary();
        Maintenance::set(self::isMaintenance($settings));
        ErrorHandler::init();
        Environment::init();
        Paths::initDataDir();
        // Katalog Arduino (BoardVersions, Board) czytany z bazy — kontenera jeszcze nie ma
        StateStore::setShared(new StateStore(StandaloneSettingsFactory::connection(), (string) DATA_DIR));
        // Wersje źródeł (Config\Version) — tabela source_versions
        SourceVersionStore::setShared(new SourceVersionStore(StandaloneSettingsFactory::connection(), (string) DATA_DIR));
        BoardVersions::init();
        Paths::initArduino();
        Paths::initOther();
        Version::init();
        Translate::get(Languages::getCurrentLanguage());
        JsonBoardDefines::init();
    }

    private static function isMaintenance(SettingsProvider $settings): bool
    {
        if (PHP_SAPI === 'cli') {
            return false;
        }
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        // Panel musi działać także w czasie przerwy technicznej — inaczej nie dałoby się jej wyłączyć
        if (is_string($uri) && str_starts_with($uri, Panel::PATH_PREFIX)) {
            return false;
        }

        return $settings->getBool('builder.maintenance');
    }
}
