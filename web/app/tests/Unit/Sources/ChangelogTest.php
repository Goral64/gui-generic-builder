<?php

declare(strict_types=1);

namespace Tests\Unit\Sources;

use App\Sources\Changelog;
use Config\Languages;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

/**
 * Lista zmian firmware ze źródeł trybu (CHANGELOG.md, CHANGELOG.<język>.md) i strona /changelog.
 */
final class ChangelogTest extends TestCase
{
    private const APP = __DIR__ . '/../../..';
    private const MARKDOWN = <<<'MD'
        # Lista zmian

        ## NX26.10.23.3

        <!-- codex-changelog: d843575..0a271a0 -->

        ### Poprawki

        - TFT (`SUPLA_TFT_ILI9341`): poprawki <b>tłumaczeń</b>.
        - [link](javascript:alert(1))

        ## NX26.10.23.2

        ### Nowe funkcje

        - BMP280 pod adresem `0x77`.
        MD;

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-changelog-' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testSplitsVersions(): void
    {
        $changelog = Changelog::fromMarkdown(self::MARKDOWN, 'pl');

        self::assertSame(['NX26.10.23.3', 'NX26.10.23.2'], array_column($changelog->versions, 'version'));
        self::assertStringContainsString('<h3>Poprawki</h3>', $changelog->versions[0]['html']);
        self::assertStringContainsString('<code>SUPLA_TFT_ILI9341</code>', $changelog->versions[0]['html']);
        self::assertStringNotContainsString('Lista zmian', $changelog->versions[0]['html']);
        self::assertStringContainsString('<code>0x77</code>', $changelog->versions[1]['html']);
    }

    public function testStripsHtmlAndUnsafeLinks(): void
    {
        $html = Changelog::fromMarkdown(self::MARKDOWN, 'pl')->versions[0]['html'];

        self::assertStringNotContainsString('codex-changelog', $html);
        self::assertStringNotContainsString('<!--', $html);
        self::assertStringNotContainsString('<b>', $html);
        self::assertStringNotContainsString('javascript:', $html);
    }

    public function testPolishFileForOtherLanguages(): void
    {
        file_put_contents($this->dir . '/CHANGELOG.md', self::MARKDOWN);

        self::assertTrue(Changelog::exists($this->dir));
        self::assertSame('pl', Changelog::fromSourceDir($this->dir, 'pl')?->language);
        self::assertSame('pl', Changelog::fromSourceDir($this->dir, 'de')?->language);
    }

    public function testTranslatedFileWhenPresent(): void
    {
        file_put_contents($this->dir . '/CHANGELOG.md', self::MARKDOWN);
        file_put_contents($this->dir . '/CHANGELOG.en.md', "# Changelog\n\n## NX26.10.23.3\n\n- English.\n");

        $changelog = Changelog::fromSourceDir($this->dir, 'en');
        self::assertSame('en', $changelog?->language);
        self::assertStringContainsString('English.', $changelog->versions[0]['html']);
        self::assertSame('pl', Changelog::fromSourceDir($this->dir, 'de')?->language);
    }

    public function testMissingFileGivesNull(): void
    {
        self::assertFalse(Changelog::exists($this->dir));
        self::assertNull(Changelog::fromSourceDir($this->dir, 'pl'));
    }

    public function testPageRouteAndNoInlineCode(): void
    {
        $routes = (string) file_get_contents(self::APP . '/config/routes.yaml');
        self::assertMatchesRegularExpression('#path: /changelog\s+controller: App\\\\Controller\\\\ChangelogController::index#', $routes);

        $template = (string) file_get_contents(self::APP . '/templates/page/changelog.html.twig');
        self::assertDoesNotMatchRegularExpression('/\son[a-z]+=/i', $template, 'Obsługa zdarzeń inline (CSP)');
        self::assertDoesNotMatchRegularExpression('/\sstyle=/i', $template, 'Styl inline (CSP)');
        self::assertDoesNotMatchRegularExpression('/<script/i', $template, 'Skrypt inline (CSP)');
    }

    public function testTextsInAllLanguages(): void
    {
        $sources = (string) file_get_contents(self::APP . '/templates/page/changelog.html.twig')
            . (string) file_get_contents(self::APP . '/templates/page/index.html.twig');
        preg_match_all("/'(changelog\\.[a-z_]+)'\\|trans/", $sources, $matches);
        $keys = array_unique($matches[1]);
        self::assertNotEmpty($keys);

        foreach (Languages::SUPPORTED_LANGUAGES as $lang) {
            $translations = Yaml::parseFile(self::APP . "/translations/messages+intl-icu.{$lang}.yaml");
            self::assertIsArray($translations);
            foreach ($keys as $key) {
                self::assertArrayHasKey($key, $translations, "Brak tekstu {$key} ({$lang})");
            }
        }
    }
}
