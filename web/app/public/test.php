<?php
/**
 * GUI-Generic Builder — tryb testowy
 * Uruchamia aplikację z TEST=true (źródła firmware z gałęzi testowej).
 * @author Goral64
 */

use App\Kernel;

// Symfony Runtime wczytuje ten plik dwukrotnie — stałe definiowane warunkowo.
if (!defined('TEST')) {
    define('TEST', true);
}
if (!defined('BASEURL')) {
    define('BASEURL', '/test');
}

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return static function (array $context): Kernel {
    /** @var string $environment */
    $environment = $context['APP_ENV'];

    return new Kernel($environment, (bool) $context['APP_DEBUG']);
};
