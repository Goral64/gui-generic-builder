<?php
/**
 * GUI-Generic Builder — tryb fork testowy (repozytorium github.fork_repository, gałąź github.fork_branch_test)
 * Dostępny tylko przy kompletnych ustawieniach (App\Sources\SourceMode); inaczej 404.
 * @author Goral64
 */

use App\Kernel;

// Symfony Runtime wczytuje ten plik dwukrotnie — stałe definiowane warunkowo.
if (!defined('TEST')) {
    define('TEST', true);
}
if (!defined('FORK')) {
    define('FORK', true);
}
if (!defined('BASEURL')) {
    define('BASEURL', '/fork-test');
}

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return static function (array $context): Kernel {
    /** @var string $environment */
    $environment = $context['APP_ENV'];

    return new Kernel($environment, (bool) $context['APP_DEBUG']);
};
