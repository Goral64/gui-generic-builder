<?php

/**
 * GUI-Generic Builder
 * ResourceCheck.php — ostrzeżenia o zasobach serwera (procesy kompilatora, wątki, pamięć)
 *
 * 2026-11: procesy kompilatora po przerwanych kompilacjach zajęły wszystkie wątki serwera — kompilacje, scheduler
 * i cron na hoście przestały działać. Sprawdzenie co minutę (scheduler) pozwala zauważyć to wcześniej.
 *
 * @author Goral64
 */

namespace App\Monitoring;

use function intdiv;
use function max;
use function min;
use function round;

final class ResourceCheck
{
    /** Procesów kompilatora może być najwyżej tyle razy więcej, niż wynika z ustawień (zapas na krótkie nakładanie) */
    private const COMPILERS_MARGIN = 2;
    private const THREADS_PERCENT = 80;
    private const MEMORY_FREE_PERCENT = 10;

    /**
     * Liczba procesów kompilatora jednej kompilacji — jak w skrypcie kompilacji (CompileLimit::jobsShell()).
     */
    public static function jobs(int $jobs, int $cpus, int $maxTotal): int
    {
        return $jobs > 0 ? $jobs : max(2, intdiv($cpus, max(1, $maxTotal)));
    }

    /**
     * @param array{cpus: int, load: list<float>, memTotal: int, memAvailable: int, threads: int, threadsMax: int, compilers: int} $system
     *
     * @return list<string>
     */
    public function warnings(array $system, int $jobs, int $maxParallel, int $maxTotal): array
    {
        $warnings = [];
        $expected = self::COMPILERS_MARGIN * max(1, min($maxParallel, $maxTotal)) * self::jobs($jobs, $system['cpus'], $maxTotal);
        if ($system['compilers'] > $expected) {
            $warnings[] = "Procesów kompilatora (cc1plus) jest {$system['compilers']}, a przy obecnych ustawieniach powinno być "
                . "najwyżej {$expected} — prawdopodobnie zostają po przerwanych kompilacjach. Pomoże restart usług kompilacji (strona Stan).";
        }
        if ($system['threadsMax'] > 0 && $system['threads'] * 100 > $system['threadsMax'] * self::THREADS_PERCENT) {
            $warnings[] = "Wątków na serwerze jest {$system['threads']} z dopuszczalnych {$system['threadsMax']} — "
                . 'po przekroczeniu limitu nie uruchomi się żaden nowy proces (także ssh i cron).';
        }
        if ($system['memTotal'] > 0 && $system['memAvailable'] * 100 < $system['memTotal'] * self::MEMORY_FREE_PERCENT) {
            $warnings[] = 'Wolnej pamięci zostało ' . round($system['memAvailable'] / 1073741824, 1) . ' GB z '
                . round($system['memTotal'] / 1073741824, 1) . ' GB.';
        }

        return $warnings;
    }
}
