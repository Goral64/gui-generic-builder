<?php
/**
 * GUI-Generic Builder
 * phpstan-bootstrap.php — definiuje stałe globalne starego kodu na potrzeby analizy statycznej
 * Ustawienia wyłącznie ze zmiennych środowiskowych i wartości domyślnych (bez bazy danych).
 */

declare(strict_types=1);

use App\Legacy\LegacyBootstrap;
use App\Settings\StandaloneSettingsFactory;

require __DIR__ . '/vendor/autoload.php';

LegacyBootstrap::run(StandaloneSettingsFactory::create(withDatabase: false));
