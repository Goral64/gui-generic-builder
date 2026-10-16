<?php

declare(strict_types=1);

namespace Tests\Unit\Converter;

use PHPUnit\Framework\TestCase;

/**
 * Strona konwertera konfiguracji GUI-Generic (.dat) → nowy GUI-Generic (.tar): trasa, skrypty bez kodu inline (CSP)
 * i teksty we wszystkich językach. Samą konwersję sprawdzają testy JS (tools/js-test.sh).
 */
final class ConverterPageTest extends TestCase
{
    private const APP = __DIR__ . '/../../..';
    private const TEMPLATE = self::APP . '/templates/page/converter.html.twig';
    private const LANGUAGES = ['pl', 'en', 'de', 'fr', 'es'];

    public function testRouteAndScripts(): void
    {
        $routes = (string) file_get_contents(self::APP . '/config/routes.yaml');
        self::assertMatchesRegularExpression('#path: /converter\s+controller: App\\\\Controller\\\\ConverterController::index#', $routes);

        $template = (string) file_get_contents(self::TEMPLATE);
        self::assertStringContainsString('<script src="/scripts/converter.js', $template);
        self::assertFileExists(self::APP . '/public/scripts/converter.js');
        self::assertFileExists(self::APP . '/public/scripts/gg-sdg-converter.js');
        self::assertFileExists(self::APP . '/public/scripts/gg-sdg-converter-texts.js');
        // moduł konwertera importowany z parametrem skryptu strony (?ts=…), żeby po wdrożeniu nie brać starej wersji z pamięci podręcznej
        self::assertStringContainsString('await import(`./gg-sdg-converter.js${new URL(import.meta.url).search}`)', (string) file_get_contents(self::APP . '/public/scripts/converter.js'));
    }

    public function testNoInlineCode(): void
    {
        $template = (string) file_get_contents(self::TEMPLATE);
        self::assertDoesNotMatchRegularExpression('/\son[a-z]+=/i', $template, 'Obsługa zdarzeń inline (CSP)');
        self::assertDoesNotMatchRegularExpression('/\sstyle=/i', $template, 'Styl inline (CSP)');
        preg_match_all('#<script(?![^>]*\ssrc=)([^>]*)>#', $template, $matches);
        foreach ($matches[1] as $attributes) {
            self::assertStringContainsString('type="application/json"', $attributes, 'Skrypt inline (CSP)');
        }
    }

    public function testTextsInAllLanguages(): void
    {
        $sources = (string) file_get_contents(self::TEMPLATE)
            . (string) file_get_contents(self::APP . '/templates/page/index.html.twig')
            . (string) file_get_contents(self::APP . '/src/Controller/ConverterController.php');
        preg_match_all('/CONV_[A-Z0-9_]+/', $sources, $matches);
        $keys = array_unique($matches[0]);
        self::assertNotEmpty($keys);

        foreach (self::LANGUAGES as $lang) {
            $translations = json_decode((string) file_get_contents(self::APP . "/src/language/{$lang}.json"), true);
            self::assertIsArray($translations);
            foreach ($keys as $key) {
                $text = $translations[$key] ?? null;
                self::assertIsString($text, "Brak tekstu {$key} w {$lang}.json");
                self::assertNotSame('', $text, "Pusty tekst {$key} w {$lang}.json");
                // F() zamienia apostrof i cudzysłów na encje, które Twig wyświetliłby dosłownie
                self::assertDoesNotMatchRegularExpression('/[\'"]/', $text, "{$key} w {$lang}.json");
            }
        }
    }
}
