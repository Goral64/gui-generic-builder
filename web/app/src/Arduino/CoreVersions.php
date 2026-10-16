<?php

/**
 * GUI-Generic Builder
 * CoreVersions.php — wersje rdzeni do wyboru w panelu: dwie starsze od niższej z wersji zainstalowanej i bazowej
 * (z obrazu, .env) i wszystkie nowsze — powrót do wersji bazowej zawsze jednym wyborem (bez wersji wstępnych)
 * @author Goral64
 */

namespace App\Arduino;

use function array_filter;
use function array_search;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function ltrim;
use function max;
use function preg_match;
use function usort;
use function version_compare;

final class CoreVersions
{
    /** Liczba wersji starszych od zainstalowanej na liście wyboru */
    public const OLDER = 2;

    /**
     * @param list<string> $releases wszystkie znane wydania (np. z `arduino-cli core search --all` albo GitHuba)
     *
     * @return list<string> od najstarszej do najnowszej
     */
    public static function selectable(array $releases, string $installed, string $base = ''): array
    {
        $versions = self::stable($releases);
        $installed = ltrim($installed, 'v');
        $base = ltrim($base, 'v');
        foreach ([$installed, $base] as $known) {
            if ($known !== '' && !in_array($known, $versions, true)) {
                $versions[] = $known;
            }
        }
        $versions = self::sorted($versions);
        // Punkt odniesienia: niższa z wersji zainstalowanej i bazowej
        $anchor = $base !== '' && ($installed === '' || version_compare($base, $installed, '<')) ? $base : $installed;
        $position = array_search($anchor, $versions, true);
        if ($position === false) {
            return $versions;
        }

        return array_slice($versions, max(0, $position - self::OLDER));
    }

    /**
     * Najnowsze stabilne wydanie albo '' gdy brak.
     *
     * @param list<string> $releases
     */
    public static function latest(array $releases): string
    {
        $versions = self::stable($releases);

        return $versions === [] ? '' : $versions[count($versions) - 1];
    }

    /**
     * Wydania stabilne (x.y.z), bez przedrostka „v”, bez powtórzeń, rosnąco.
     *
     * @param list<string> $releases
     *
     * @return list<string>
     */
    public static function stable(array $releases): array
    {
        $versions = [];
        foreach ($releases as $release) {
            $version = ltrim($release, 'v');
            if (preg_match('/^\d+\.\d+\.\d+$/', $version) === 1) {
                $versions[] = $version;
            }
        }

        return self::sorted(array_values(array_unique($versions)));
    }

    /**
     * @param list<string> $versions
     *
     * @return list<string>
     */
    private static function sorted(array $versions): array
    {
        usort($versions, static fn(string $a, string $b): int => version_compare($a, $b));

        return array_values(array_filter($versions, static fn(string $v): bool => $v !== ''));
    }
}
