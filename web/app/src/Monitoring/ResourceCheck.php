<?php

/**
 * GUI-Generic Builder
 * ResourceCheck.php — ostrzeżenia o zasobach serwera (procesy kompilatora, wątki, pamięć)
 *
 * Procesy kompilatora, które zostały po przerwanych kompilacjach, mogą zająć wszystkie wątki serwera — stają wtedy
 * kompilacje, scheduler i cron na hoście. Sprawdzenie co minutę (scheduler) pozwala zauważyć to wcześniej.
 *
 * @author Goral64
 */

namespace App\Monitoring;

use function max;
use function min;
use function round;

final class ResourceCheck
{
    /** Procesów kompilatora może być najwyżej tyle razy więcej, niż wynika z ustawień (zapas na krótkie nakładanie) */
    private const COMPILERS_MARGIN = 2;
    /** Zombie w kontenerach kompilacji — proces główny kontenera je sprząta, więc kilka chwilowo jest normalne */
    private const ZOMBIES_MAX = 50;
    private const THREADS_PERCENT = 80;
    private const MEMORY_FREE_PERCENT = 10;

    /**
     * Łączna liczba procesów kompilatora przy $running kompilacjach naraz — jak w skrypcie kompilacji
     * (CompileLimit::jobsShell()): ustawiona wartość na kompilację albo rdzenie dzielone między kompilacje, najmniej 2.
     */
    public static function compilers(int $jobs, int $cpus, int $running): int
    {
        $running = max(1, $running);

        return $jobs > 0 ? $jobs * $running : max($cpus, 2 * $running);
    }

    /**
     * @param array{cpus: int, load: list<float>, memTotal: int, memAvailable: int, threads: int, threadsMax: int, compilers: int, zombies: int} $system
     *
     * @return list<string>
     */
    public function warnings(array $system, int $jobs, int $maxParallel, int $maxTotal): array
    {
        $warnings = [];
        $expected = self::COMPILERS_MARGIN * self::compilers($jobs, $system['cpus'], min($maxParallel, $maxTotal));
        if ($system['compilers'] > $expected) {
            $warnings[] = "Procesów kompilatora (cc1plus) jest {$system['compilers']}, a przy obecnych ustawieniach powinno być "
                . "najwyżej {$expected} — prawdopodobnie zostają po przerwanych kompilacjach. Pomoże restart usług kompilacji (strona Stan).";
        }
        if ($system['zombies'] > self::ZOMBIES_MAX) {
            $warnings[] = "Niesprzątniętych procesów (zombie) w kontenerach kompilacji jest {$system['zombies']} — kontener działa "
                . 'bez procesu głównego, który je sprząta (stara konfiguracja). Pomoże restart usług kompilacji (strona Stan).';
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
