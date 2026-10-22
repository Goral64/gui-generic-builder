<?php

/**
 * GUI-Generic Builder
 * LanguagesTest.php — powrót po zmianie języka (?lang=) na stronę bieżącego trybu, język zamówienia, wykrywanie języka
 * @author Goral64
 */

declare(strict_types=1);

namespace Tests\Unit\Config;

use App\Sources\SourceMode;
use Config\Languages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LanguagesTest extends TestCase
{
    /**
     * Punkty wejścia trybów; index.php nie definiuje BASEURL — ustawia ją LegacyBootstrap (/)
     *
     * @return iterable<string, array{string, SourceMode}>
     */
    public static function entryPoints(): iterable
    {
        yield 'główny' => ['index.php', SourceMode::Main];
        yield 'testowy' => ['test.php', SourceMode::Test];
        yield 'fork' => ['fork.php', SourceMode::Fork];
        yield 'fork testowy' => ['fork-test.php', SourceMode::ForkTest];
    }

    #[DataProvider('entryPoints')]
    public function testZmianaJezykaZostajeWTrybiePunktuWejscia(string $file, SourceMode $mode): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../../public/' . $file);
        $baseUrl = preg_match("/define\\('BASEURL', '([^']*)'\\)/", $source, $match) === 1 ? $match[1] : '/';

        self::assertSame($mode->urlPrefix() . '/', Languages::redirectUrl($baseUrl));
    }

    public function testUkosnikNaKoncuBaseUrl(): void
    {
        self::assertSame('/', Languages::redirectUrl('/'));
        self::assertSame('/', Languages::redirectUrl(''));
        self::assertSame('/test/', Languages::redirectUrl('/test'));
        self::assertSame('/test/', Languages::redirectUrl('/test/'));
    }

    public function testZeStronyKonwerteraWracaNaKonwerter(): void
    {
        self::assertSame('/converter', Languages::redirectUrl('/', '/converter?lang=en'));
        self::assertSame('/test/converter', Languages::redirectUrl('/test', '/test/converter?lang=de'));
        self::assertSame('/', Languages::redirectUrl('/', '/?lang=en'));
        self::assertSame('/', Languages::redirectUrl('/', '/firmware?lang=en'));
    }

    public function testJezykZamowieniaZeSciezki(): void
    {
        self::assertSame('de', Languages::orderLanguage('bv26.10.03/gvNX26.10.20.9/de/0123456789abcdef0123456789abcdef'));
        self::assertSame('en', Languages::orderLanguage('test/bv26.10.03/gvNX26.10.20.9/en/0123456789abcdef0123456789abcdef'));
        // Zamówienia z 2025 r. bez segmentu języka i nierozpoznana ścieżka — pl
        self::assertSame('pl', Languages::orderLanguage('bv6.1/gv25.03.01//0123456789abcdef0123456789abcdef'));
        self::assertSame('pl', Languages::orderLanguage('bv6.1/gv25.03.01/xx/0123456789abcdef0123456789abcdef'));
        self::assertSame('pl', Languages::orderLanguage(''));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptLanguages(): iterable
    {
        yield 'niemiecki' => ['de-DE,de;q=0.9,en;q=0.8', 'de'];
        yield 'pierwszy obsługiwany' => ['cs-CZ,cs;q=0.9,fr;q=0.8,en;q=0.7', 'fr'];
        yield 'wielkie litery' => ['EN-US', 'en'];
        yield 'żaden obsługiwany' => ['cs-CZ,cs;q=0.9', 'pl'];
        yield 'pusty' => ['', 'pl'];
    }

    #[DataProvider('acceptLanguages')]
    public function testWykrywanieJezykaPrzegladarki(string $acceptLanguage, string $expected): void
    {
        $saved = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null;
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $acceptLanguage;
        try {
            (new \ReflectionMethod(Languages::class, 'detectLanguage'))->invoke(null);
            self::assertSame($expected, (new \ReflectionProperty(Languages::class, 'currentLanguage'))->getValue());
        } finally {
            $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $saved;
        }
    }

    public function testFlagaINazwaJezyka(): void
    {
        self::assertSame('gb', Languages::flag('en'));
        self::assertSame('cz', Languages::flag('cs'));
        self::assertSame('ua', Languages::flag('uk'));
        self::assertSame('de', Languages::flag('de'));
        self::assertSame('Deutsch', Languages::name('de'));
        self::assertSame('xx', Languages::name('xx'));
    }

    public function testKazdyJezykStronyMaNazweISlownik(): void
    {
        foreach (Languages::SUPPORTED_LANGUAGES as $lang) {
            self::assertArrayHasKey($lang, Languages::LANGUAGE_NAMES);
            self::assertFileExists(__DIR__ . '/../../../src/language/' . $lang . '.json');
        }
    }

    public function testSlownikiMajaTeSameKlucze(): void
    {
        $dir = __DIR__ . '/../../../src/language/';
        $keys = static function (string $lang) use ($dir): array {
            $data = json_decode((string) file_get_contents($dir . $lang . '.json'), true, 512, JSON_THROW_ON_ERROR);
            $list = array_keys(is_array($data) ? $data : []);
            sort($list);

            return $list;
        };
        foreach (Languages::SUPPORTED_LANGUAGES as $lang) {
            self::assertSame($keys('en'), $keys($lang), "Słownik {$lang}.json ma inne klucze niż en.json");
        }
    }
}
