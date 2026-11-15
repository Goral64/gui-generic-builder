<?php

/**
 * GUI-Generic Builder
 * Fragments.php — fragmenty HTML odpowiedzi formularza (okno komunikatu, strony błędów) z szablonów Twig
 *
 * Własne środowisko Twig bez kontenera Symfony: fragmenty powstają także przed startem jądra (przerwa techniczna,
 * obsługa wyjątków) i w starym kodzie tworzonym statycznie. Szablony dostają gotowe, przetłumaczone teksty;
 * wszystkie wartości są escapowane.
 *
 * @author Goral64
 */

namespace App\View;

use Twig\Environment;
use Twig\Loader\FilesystemLoader;

use function dirname;
use function is_dir;
use function is_writable;
use function mkdir;

final class Fragments
{
    public const OK = 'ok';
    public const ERROR = 'error';

    private static ?Environment $twig = null;

    /**
     * @param array<string, mixed> $context
     */
    public static function render(string $template, array $context = []): string
    {
        return self::twig()->render($template . '.html.twig', $context);
    }

    /**
     * Nagłówek okna komunikatu: tytuł i kolejne wiersze pod nim (np. GUID).
     *
     * @param list<string> $lines
     */
    public static function message(string $kind, string $title, array $lines = []): string
    {
        return self::render('message', ['kind' => $kind, 'title' => $title, 'lines' => $lines]);
    }

    /**
     * Szczegóły pod nagłówkiem — lista pozycji (zob. templates/fragment/details.html.twig).
     *
     * @param list<array<string, mixed>> $items
     */
    public static function details(array $items): string
    {
        return self::render('details', ['items' => $items]);
    }

    /**
     * Szczegóły z samego tekstu (znaki nowego wiersza zamieniane na <br>).
     */
    public static function text(string $text): string
    {
        return self::details([['type' => 'text', 'text' => $text]]);
    }

    /**
     * Dziennik kompilacji jako tekst — zawiera dane z zamówienia, nigdy nie jest traktowany jak HTML.
     */
    public static function log(string $log): string
    {
        return self::render('log', ['log' => $log]);
    }

    private static function twig(): Environment
    {
        if (self::$twig === null) {
            $root = dirname(__DIR__, 2);
            $cache = $root . '/var/cache/fragment';
            if (!is_dir($cache)) {
                @mkdir($cache, 0777, true);
            }
            self::$twig = new Environment(new FilesystemLoader($root . '/templates/fragment'), [
                'autoescape' => 'html',
                'strict_variables' => true,
                'cache' => is_dir($cache) && is_writable($cache) ? $cache : false,
                // Szablon zmieniony przy wdrożeniu jest kompilowany ponownie bez czyszczenia cache
                'auto_reload' => true,
            ]);
        }

        return self::$twig;
    }
}
