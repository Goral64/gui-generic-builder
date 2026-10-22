<?php

declare(strict_types=1);

namespace Tests\Unit\Converter;

use Config\Languages;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Strona konwertera konfiguracji GUI-Generic (.dat) → nowy GUI-Generic (.tar): trasa, skrypty bez kodu inline (CSP)
 * i teksty we wszystkich językach. Samą konwersję sprawdzają testy JS (tools/js-test.sh).
 */
final class ConverterPageTest extends TestCase
{
    private const APP = __DIR__ . '/../../..';
    private const TEMPLATE = self::APP . '/templates/page/converter.html.twig';
    private const LANGUAGES = Languages::SUPPORTED_LANGUAGES;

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
            $translations = Yaml::parseFile(self::APP . "/translations/messages+intl-icu.{$lang}.yaml");
            self::assertIsArray($translations);
            foreach ($keys as $key) {
                // Skrypt strony używa nazw CONV_*, słownik — converter.* (ConverterController::translationKey)
                $id = 'converter.' . strtolower(substr($key, 5));
                $text = $translations[$id] ?? null;
                self::assertIsString($text, "Brak tekstu {$id} ({$lang})");
                self::assertNotSame('', $text, "Pusty tekst {$id} ({$lang})");
                // F() zamienia apostrof i cudzysłów na encje, które skrypt wyświetliłby dosłownie
                self::assertDoesNotMatchRegularExpression('/[\'"]/', $text, "{$id} ({$lang})");
            }
        }
    }
}
