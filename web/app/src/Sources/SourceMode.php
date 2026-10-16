<?php

/**
 * GUI-Generic Builder
 * SourceMode.php — tryby buildera i ich źródła GUI-Generic: główny (/), testowy (/test), fork (/fork),
 * fork testowy (/fork-test)
 *
 * Tryb istnieje tylko przy kompletnych ustawieniach (repozytorium i gałąź). Jego kopia repozytorium leży
 * w app_data/github/<katalog>, a dowiązanie do bibliotek w app_data/code/<lib…> — tworzy je i usuwa
 * synchronizacja źródeł (SourcesSync) według ustawień.
 *
 * Prefiks ścieżki zamówienia (test/, fork/, fork-test/) jest też składnikiem GUID zamówienia, więc te same opcje
 * w różnych trybach to różne firmware; tryb główny nie ma prefiksu (GUID zamówień głównych bez zmian).
 *
 * @author Goral64
 */

namespace App\Sources;

use App\Settings\Settings;
use App\Settings\SettingsProvider;

use function defined;
use function explode;
use function is_dir;
use function str_starts_with;

enum SourceMode: string
{
    case Main = 'main';
    case Test = 'test';
    case Fork = 'fork';
    case ForkTest = 'fork-test';

    public static function fromFlags(bool $test, bool $fork): self
    {
        return match (true) {
            $fork && $test => self::ForkTest,
            $fork => self::Fork,
            $test => self::Test,
            default => self::Main,
        };
    }

    /**
     * Tryb bieżącego żądania — ze stałych TEST i FORK ustawianych przez punkt wejścia (public/test.php, fork.php …).
     */
    public static function current(): self
    {
        return self::fromFlags(defined('TEST') && TEST === true, defined('FORK') && FORK === true);
    }

    /**
     * Tryb po prefiksie ścieżki zamówienia; null, gdy prefiks nie jest znany.
     */
    public static function fromOrderPrefix(string $prefix): ?self
    {
        foreach (self::cases() as $mode) {
            if ($mode->orderPrefix() === $prefix) {
                return $mode;
            }
        }

        return null;
    }

    /**
     * Tryb zamówienia po jego ścieżce (np. fork/bv6.1/gv26.09.22/pl/<hash>); bez prefiksu — tryb główny.
     */
    public static function fromOrderPath(string $path): self
    {
        $first = explode('/', $path)[0];

        return str_starts_with($first, 'bv') ? self::Main : (self::fromOrderPrefix($first) ?? self::Main);
    }

    /** Katalog repozytorium w app_data/github */
    public function directory(): string
    {
        return match ($this) {
            self::Main => 'gg',
            self::Test => 'gg-test',
            self::Fork => 'gg-fork',
            self::ForkTest => 'gg-fork-test',
        };
    }

    /** Dowiązanie w app_data/code do katalogu lib repozytorium */
    public function libLink(): string
    {
        return match ($this) {
            self::Main => 'lib',
            self::Test => 'lib-test',
            self::Fork => 'lib-fork',
            self::ForkTest => 'lib-fork-test',
        };
    }

    /** Pierwszy człon ścieżki zamówienia; pusty dla trybu głównego */
    public function orderPrefix(): string
    {
        return $this === self::Main ? '' : $this->value;
    }

    /** Prefiks adresu strony; pusty dla trybu głównego */
    public function urlPrefix(): string
    {
        return $this === self::Main ? '' : '/' . $this->value;
    }

    public function isTest(): bool
    {
        return $this === self::Test || $this === self::ForkTest;
    }

    public function isFork(): bool
    {
        return $this === self::Fork || $this === self::ForkTest;
    }

    public function repositoryKey(): string
    {
        return $this->isFork() ? 'github.fork_repository' : 'github.repository';
    }

    public function branchKey(): string
    {
        return match ($this) {
            self::Main => 'github.branch',
            self::Test => 'github.branch_test',
            self::Fork => 'github.fork_branch',
            self::ForkTest => 'github.fork_branch_test',
        };
    }

    public function tokenKey(): string
    {
        return $this->isFork() ? 'github.fork_token' : 'github.token';
    }

    /** Klucz zapisanej wersji GUI-Generic (tabela source_versions, dawne pliki guiVer…) */
    public function guiVersionKey(): string
    {
        return match ($this) {
            self::Main => 'guiVer',
            self::Test => 'guiVerTest',
            self::Fork => 'guiVerFork',
            self::ForkTest => 'guiVerTestFork',
        };
    }

    /** Klucz zapisanej wersji pliku builder.json (J) — wykrywanie zmiany pliku w repozytorium */
    public function jsonVersionKey(): string
    {
        return match ($this) {
            self::Main => 'jsonVer',
            self::Test => 'jsonVerTest',
            self::Fork => 'jsonVerFork',
            self::ForkTest => 'jsonVerTestFork',
        };
    }


    public function label(): string
    {
        return match ($this) {
            self::Main => 'główny',
            self::Test => 'testowy',
            self::Fork => 'fork',
            self::ForkTest => 'fork testowy',
        };
    }

    /**
     * Czy tryb ma kompletne ustawienia (repozytorium i gałąź). Bez dostawcy — ustawienia starego kodu (Settings).
     */
    public function isConfigured(?SettingsProvider $settings = null): bool
    {
        $get = $settings !== null ? $settings->get(...) : Settings::get(...);

        return $get($this->repositoryKey()) !== '' && $get($this->branchKey()) !== '';
    }

    public function sourceDir(string $dataDir): string
    {
        return $dataDir . '/github/' . $this->directory();
    }

    /**
     * Powód niedostępności trybu dla SourceUnavailablePage (gdy !isReady()).
     */
    public function unavailableReason(string $dataDir, ?SettingsProvider $settings = null): string
    {
        return match (true) {
            !$this->isConfigured($settings) => SourceUnavailablePage::MISSING,
            SourceIdentity::isRejected($this->sourceDir($dataDir)) => SourceUnavailablePage::REJECTED,
            default => SourceUnavailablePage::PREPARING,
        };
    }

    /**
     * Czy tryb może przyjmować zamówienia: ustawienia kompletne, repozytorium już sklonowane i nieodrzucone
     * (SourceIdentity — inny projekt niż SuplaDeviceGUI).
     */
    public function isReady(string $dataDir, ?SettingsProvider $settings = null): bool
    {
        return $this->isConfigured($settings) && is_dir($this->sourceDir($dataDir) . '/.git')
            && !SourceIdentity::isRejected($this->sourceDir($dataDir));
    }
}
