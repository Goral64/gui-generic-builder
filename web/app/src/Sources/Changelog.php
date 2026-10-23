<?php

/**
 * GUI-Generic Builder
 * Changelog.php — lista zmian firmware ze źródeł trybu (CHANGELOG.md)
 *
 * Plik po polsku: CHANGELOG.md; inne języki: CHANGELOG.<język>.md (np. CHANGELOG.en.md), gdy jest — inaczej polski.
 * Każda wersja to sekcja „## <BUILD_VERSION>”; tekst przed pierwszą sekcją (tytuł pliku) jest pomijany.
 * Markdown zamieniany na HTML bez surowego HTML z pliku (komentarze generatora też znikają) i bez niebezpiecznych linków.
 *
 * @author Goral64
 */

namespace App\Sources;

use League\CommonMark\CommonMarkConverter;

use function array_slice;
use function file_get_contents;
use function is_file;
use function preg_split;
use function substr;
use function trim;

final class Changelog
{
    public const FILE = 'CHANGELOG.md';
    public const DEFAULT_LANGUAGE = 'pl';

    /**
     * @param string $language język pliku (pl albo język z pliku CHANGELOG.<język>.md)
     * @param list<array{version: string, html: string}> $versions wersje w kolejności z pliku (najnowsza pierwsza)
     */
    private function __construct(
        public readonly string $language,
        public readonly array $versions,
    ) {}

    /**
     * @param string $sourceDir katalog repozytorium firmware bieżącego trybu (np. app_data/github/gg)
     * @param string $language język strony
     */
    public static function fromSourceDir(string $sourceDir, string $language): ?self
    {
        $file = self::file($sourceDir, $language);
        if ($file === null) {
            return null;
        }

        return self::fromMarkdown((string) file_get_contents($file), $file === $sourceDir . '/' . self::FILE ? self::DEFAULT_LANGUAGE : $language);
    }

    public static function exists(string $sourceDir): bool
    {
        return is_file($sourceDir . '/' . self::FILE);
    }

    public static function fromMarkdown(string $markdown, string $language): self
    {
        $converter = new CommonMarkConverter(['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $versions = [];
        $sections = preg_split('/^## +/m', $markdown) ?: [];
        // Pierwszy kawałek to tekst przed pierwszą wersją (tytuł pliku)
        foreach (array_slice($sections, 1) as $section) {
            $parts = preg_split('/\R/', $section, 2) ?: [];
            $version = trim($parts[0] ?? '');
            if ($version === '') {
                continue;
            }
            $versions[] = [
                'version' => $version,
                'html'    => trim($converter->convert($parts[1] ?? '')->getContent()),
            ];
        }

        return new self($language, $versions);
    }

    private static function file(string $sourceDir, string $language): ?string
    {
        if ($language !== self::DEFAULT_LANGUAGE) {
            $translated = $sourceDir . '/' . substr(self::FILE, 0, -3) . '.' . $language . '.md';
            if (is_file($translated)) {
                return $translated;
            }
        }
        $file = $sourceDir . '/' . self::FILE;

        return is_file($file) ? $file : null;
    }
}
