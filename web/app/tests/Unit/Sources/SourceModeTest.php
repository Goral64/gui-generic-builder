<?php

declare(strict_types=1);

namespace Tests\Unit\Sources;

use App\Settings\SettingsCatalog;
use App\Settings\SettingsProvider;
use App\Settings\Section\GithubSettings;
use App\Settings\SecretCipher;
use App\Sources\OrderPath;
use App\Sources\SourceMode;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

/**
 * Tryby buildera: konfiguracja z ustawień github.*, prefiksy ścieżek zamówień, katalogi źródeł.
 */
final class SourceModeTest extends TestCase
{
    /**
     * @param array<string, string> $values
     */
    private function settings(array $values): SettingsProvider
    {
        $connection = $this->createStub(Connection::class);
        $rows = [];
        foreach ($values as $name => $value) {
            $rows[] = ['name' => $name, 'value' => $value, 'encrypted' => 0];
        }
        $connection->method('fetchAllAssociative')->willReturn($rows);

        return new SettingsProvider($connection, new SettingsCatalog([new GithubSettings()]), new SecretCipher(SecretCipher::generateKey()));
    }

    public function testKazdyTrybWymagaRepozytoriumIGaleziSwojegoZrodla(): void
    {
        $settings = $this->settings([
            'github.repository' => 'https://github.com/krycha88/GUI-Generic',
            'github.branch' => 'master',
            'github.branch_test' => '',
            'github.fork_repository' => 'https://github.com/Goral64/GUI-Generic',
            'github.fork_branch' => '',
            'github.fork_branch_test' => 'develop',
        ]);

        self::assertTrue(SourceMode::Main->isConfigured($settings));
        self::assertFalse(SourceMode::Test->isConfigured($settings));
        self::assertFalse(SourceMode::Fork->isConfigured($settings));
        self::assertTrue(SourceMode::ForkTest->isConfigured($settings));
    }

    public function testForkNiezaleznyOdZrodlaGlownego(): void
    {
        $settings = $this->settings([
            'github.repository' => '',
            'github.branch' => 'master',
            'github.fork_repository' => 'https://github.com/Goral64/GUI-Generic',
            'github.fork_branch' => 'master',
        ]);

        self::assertFalse(SourceMode::Main->isConfigured($settings));
        self::assertTrue(SourceMode::Fork->isConfigured($settings));
    }

    public function testNazwyKatalogowIPrefiksy(): void
    {
        self::assertSame(['gg', 'gg-test', 'gg-fork', 'gg-fork-test'], array_map(fn(SourceMode $m) => $m->directory(), SourceMode::cases()));
        self::assertSame(['lib', 'lib-test', 'lib-fork', 'lib-fork-test'], array_map(fn(SourceMode $m) => $m->libLink(), SourceMode::cases()));
        // Prefiksy zamówień głównych i testowych bez zmian — od nich zależy GUID istniejących zamówień
        self::assertSame(['', 'test', 'fork', 'fork-test'], array_map(fn(SourceMode $m) => $m->orderPrefix(), SourceMode::cases()));
        self::assertSame(['', '/test', '/fork', '/fork-test'], array_map(fn(SourceMode $m) => $m->urlPrefix(), SourceMode::cases()));
    }

    public function testTrybZFlag(): void
    {
        self::assertSame(SourceMode::Main, SourceMode::fromFlags(false, false));
        self::assertSame(SourceMode::Test, SourceMode::fromFlags(true, false));
        self::assertSame(SourceMode::Fork, SourceMode::fromFlags(false, true));
        self::assertSame(SourceMode::ForkTest, SourceMode::fromFlags(true, true));
    }

    public function testSciezkaZamowienia(): void
    {
        $hash = 'aa8830f88cb2eee4889a5ecc30d843c7';
        foreach (['' => SourceMode::Main, 'test/' => SourceMode::Test, 'fork/' => SourceMode::Fork, 'fork-test/' => SourceMode::ForkTest] as $prefix => $mode) {
            $path = OrderPath::parse($prefix . "bv6.1/gv26.09.22/pl/{$hash}");
            self::assertNotNull($path);
            self::assertSame($mode, $path->mode);
            self::assertSame(['bv6.1', 'gv26.09.22', 'pl', $hash], [$path->bv, $path->gv, $path->lang, $path->hash]);
            self::assertSame($mode, SourceMode::fromOrderPath($prefix . "bv6.1/gv26.09.22/pl/{$hash}"));
        }
        // Dawny, nigdy nieużyty prefiks forka testowego i śmieci nie są ścieżką zamówienia
        self::assertNull(OrderPath::parse("testfork/bv6.1/gv26.09.22/pl/{$hash}"));
        self::assertNull(OrderPath::parse('bv6.1/gv26.09.22/pl'));
        self::assertNull(OrderPath::parse("symlinks/{$hash}"));
    }
}
