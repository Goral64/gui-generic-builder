<?php

/**
 * GUI-Generic Builder
 * LanguagesTest.php — powrót po zmianie języka (?lang=) na stronę bieżącego trybu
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
}
