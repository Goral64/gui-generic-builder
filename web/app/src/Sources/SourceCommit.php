<?php

/**
 * GUI-Generic Builder
 * SourceCommit.php — commit źródeł, z którego skompiluje się zamówienie
 *
 * Zamówienie zapamiętuje commit z chwili złożenia, a kolejka (automation) rozpakowuje dokładnie ten commit przed
 * kompilacją. Aktualizacja źródeł trybu (guiVer*.sh, synchronizacja) w czasie oczekiwania w kolejce nie zmienia
 * wtedy kodu, który trafia pod wersję zamówienia.
 *
 * Tryb główny i fork: lokalny HEAD repozytorium (przechodzi na nową wersję tylko przy zmianie wersji). Tryby testowe:
 * HEAD gałęzi na GitHubie (dawniej kolejka aktualizowała źródła testowe tuż przed kompilacją), zapasowo lokalny HEAD.
 * Panel i strona nie uruchamiają gita (repozytoria należą do roota) — HEAD czytany z plików .git.
 *
 * @author Goral64
 */

namespace App\Sources;

use App\Settings\Settings;
use Config\Version;

use function file_get_contents;
use function is_file;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function sprintf;
use function stream_context_create;
use function trim;

final class SourceCommit
{
    private const SHA = '/^[0-9a-f]{40}$/';
    private const API = 'https://api.github.com/repos/%s/commits/%s';

    /**
     * Commit dla zamówienia w wersji $guiVersion; null — źródeł w tej wersji jeszcze nie ma (trwa albo nie udała się
     * aktualizacja), więc zamówienia nie da się teraz poprawnie skompilować.
     */
    public static function forOrder(SourceMode $mode, string $dataDir, string $guiVersion): ?string
    {
        if ($mode->isTest()) {
            $remote = self::remoteHead(
                Settings::get($mode->repositoryKey()),
                Settings::get($mode->branchKey()),
                Settings::get($mode->tokenKey()),
            );
            if ($remote !== null) {
                return $remote;
            }
        }
        if (self::updatePending($dataDir, $mode)) {
            return null;
        }
        $sourceDir = $mode->sourceDir($dataDir);
        $local = Version::guiVersionFrom((string) @file_get_contents($sourceDir . '/platformio.ini'));
        if ($local !== $guiVersion) {
            return null;
        }

        return self::localHead($sourceDir);
    }

    /**
     * Czy czeka albo trwa aktualizacja źródeł trybu (skrypt guiVer*.sh z Config\Version, w trakcie: .sh.pull).
     */
    public static function updatePending(string $dataDir, SourceMode $mode): bool
    {
        $script = $dataDir . '/' . $mode->guiVersionKey() . '.sh';

        return is_file($script) || is_file($script . '.pull');
    }

    /**
     * HEAD repozytorium z plików .git: odłączony HEAD, plik gałęzi albo packed-refs.
     */
    public static function localHead(string $sourceDir): ?string
    {
        $gitDir = $sourceDir . '/.git';
        $head = trim((string) @file_get_contents($gitDir . '/HEAD'));
        if (preg_match(self::SHA, $head) === 1) {
            return $head;
        }
        if (preg_match('/^ref: (refs\/\S+)$/', $head, $match) !== 1) {
            return null;
        }
        $ref = trim((string) @file_get_contents($gitDir . '/' . $match[1]));
        if (preg_match(self::SHA, $ref) === 1) {
            return $ref;
        }
        $packed = (string) @file_get_contents($gitDir . '/packed-refs');
        if (preg_match('/^([0-9a-f]{40}) ' . preg_quote($match[1], '/') . '$/m', $packed, $line) === 1) {
            return $line[1];
        }

        return null;
    }

    /**
     * HEAD gałęzi na GitHubie (API, odpowiedź w postaci samego SHA); null — brak odpowiedzi albo inne repozytorium.
     */
    public static function remoteHead(string $repository, string $branch, string $token): ?string
    {
        $url = self::apiUrl($repository, $branch);
        if ($url === null) {
            return null;
        }
        $options = Version::httpOptions($token !== '' ? $token : null);
        $options['http']['header'] = ($options['http']['header'] ?? "User-Agent: PHP\r\n") . "Accept: application/vnd.github.sha\r\n";
        $sha = trim((string) @file_get_contents($url, false, stream_context_create($options)));

        return preg_match(self::SHA, $sha) === 1 ? $sha : null;
    }

    /**
     * Adres API commita gałęzi z adresu repozytorium (https://github.com/<właściciel>/<repo>[.git]).
     */
    public static function apiUrl(string $repository, string $branch): ?string
    {
        if ($branch === '' || preg_match('#^https://github\.com/([\w.-]+/[\w.-]+?)(?:\.git)?/?$#', $repository, $match) !== 1) {
            return null;
        }

        return sprintf(self::API, $match[1], (string) preg_replace('/[^\w.\/-]/', '', $branch));
    }
}
