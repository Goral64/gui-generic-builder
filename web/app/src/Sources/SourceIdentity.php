<?php

/**
 * GUI-Generic Builder
 * SourceIdentity.php — tożsamość źródeł firmware: builder współpracuje tylko z GUI-Generic i jego forkami
 *
 * Repozytorium źródeł musi zawierać w historii gałęzi jeden z początkowych commitów projektu. Fork z GitHuba ma tę
 * historię, inny projekt (także nowy SuplaDeviceGUI) — nie. Lista jest w kodzie, a nie w ustawieniach: gdy projekt
 * zacznie historię od nowa, dopisuje się tu jego nowy początkowy commit.
 *
 * @author Goral64
 */

namespace App\Sources;

use function array_keys;
use function escapeshellarg;
use function file_put_contents;
use function implode;
use function is_file;
use function trim;
use function file_get_contents;
use function unlink;

final class SourceIdentity
{
    /** Nazwa projektu w komunikatach */
    public const PROJECT = 'GUI-Generic';

    /** Początkowe commity projektu => skąd pochodzą */
    public const ROOTS = [
        'c5e39b0a77c79cdf685e63758317d650d16f5e2c' => 'Espablo/GUI-Generic, Add files via upload 2020-09-07',
    ];

    /** Plik w .git źródeł: commit odniesienia potwierdzony przy synchronizacji (czyta go skrypt kolejki) */
    private const ACCEPTED_FILE = 'ggb-zrodla';

    /** Plik w .git źródeł: powód odrzucenia repozytorium (tryb niedostępny do czasu poprawy ustawień) */
    private const REJECTED_FILE = 'ggb-zrodla-odrzucone';

    /**
     * Komunikat odrzucenia repozytorium o adresie $url (bez tokenu).
     */
    public static function rejectionMessage(string $url, string $branch): string
    {
        return "repozytorium {$url} (gałąź {$branch}) nie jest projektem " . self::PROJECT
            . ' ani jego forkiem — brak w historii commitu odniesienia; źródła nie zostały zmienione';
    }

    /**
     * Fragment skryptu powłoki: kod wyjścia 0, gdy rewizja $ref (w bieżącym katalogu repozytorium) pochodzi
     * od jednego z początkowych commitów projektu.
     */
    public static function shellCheck(string $ref): string
    {
        $checks = [];
        foreach (array_keys(self::ROOTS) as $root) {
            $checks[] = 'git merge-base --is-ancestor ' . $root . ' ' . escapeshellarg($ref) . ' 2>/dev/null';
        }

        return '{ ' . implode(' || ', $checks) . '; }';
    }

    public static function isRejected(string $sourceDir): bool
    {
        return is_file($sourceDir . '/.git/' . self::REJECTED_FILE);
    }

    public static function rejectionReason(string $sourceDir): ?string
    {
        $file = $sourceDir . '/.git/' . self::REJECTED_FILE;

        return is_file($file) ? trim((string) file_get_contents($file)) : null;
    }

    /**
     * Zapis wyniku kontroli w .git źródeł: commit odniesienia albo powód odrzucenia.
     */
    public static function record(string $sourceDir, ?string $root, string $reason = ''): void
    {
        $accepted = $sourceDir . '/.git/' . self::ACCEPTED_FILE;
        $rejected = $sourceDir . '/.git/' . self::REJECTED_FILE;
        if ($root !== null) {
            file_put_contents($accepted, $root . "\n");
            if (is_file($rejected)) {
                unlink($rejected);
            }

            return;
        }
        if (is_file($accepted)) {
            unlink($accepted);
        }
        file_put_contents($rejected, $reason . "\n");
    }
}
