<?php

/**
 * GUI-Generic Builder
 * CompilerDiagnostics.php — procesy i liczniki cgroup kontenerów kompilacji dla strony Diagnostyka w panelu
 *
 * Bez dostępu do serwera (SSH) panel jest jedynym miejscem, w którym widać, co zostaje w kontenerach kompilacji
 * po zakończonych kompilacjach. Zbiera scheduler (ma dostęp do Dockera) co minutę, czyta panel.
 *
 * @author Goral64
 */

namespace App\Monitoring;

use App\State\StateStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

use function array_slice;
use function array_values;
use function count;
use function explode;
use function is_array;
use function ltrim;
use function max;
use function mb_substr;
use function preg_match;
use function preg_split;
use function str_starts_with;
use function time;
use function trim;
use function uasort;

final class CompilerDiagnostics
{
    public const STATE_KEY = 'runtime.compiler_diagnostics';

    /** Kontenery kompilacji (przyrostek nazwy po DOCKER_PREFIX) */
    public const SERVICES = ['arduino_cli', 'platformio'];

    private const TIMEOUT = 30;

    /** Najwięcej wierszy listy procesów na kontener */
    private const ROWS_MAX = 300;

    private const ARGS_MAX = 600;

    /** Próbki co minutę z ostatniej doby */
    private const HISTORY_MAX = 1440;

    /** Liczniki cgroup kontenera: v2 (pliki wprost w /sys/fs/cgroup) albo v1 (podkatalogi kontrolerów, np. Docker ze snapa) */
    private const CGROUP_SCRIPT = 'for f in pids.current pids.max pids.events memory.current memory.peak memory.max '
        . 'memory.events cpu.max cpu.stat pids/pids.current pids/pids.max pids/pids.events memory/memory.usage_in_bytes '
        . 'memory/memory.max_usage_in_bytes memory/memory.limit_in_bytes memory/memory.failcnt memory/memory.oom_control '
        . 'cpu/cpu.cfs_quota_us cpu/cpu.cfs_period_us cpu/cpu.shares cpu/cpu.stat; '
        . 'do [ -f /sys/fs/cgroup/$f ] && echo "== $f" && cat /sys/fs/cgroup/$f; done; '
        . 'echo "== /proc/self/cgroup"; cat /proc/self/cgroup; echo "== limit procesów"; grep -i "max processes" /proc/self/limits; true';

    public function __construct(
        #[Autowire('%env(default::DOCKER_PREFIX)%')]
        private readonly ?string $dockerPrefix,
        private readonly StateStore $state,
    ) {}

    /**
     * Zbiera stan kontenerów i dopisuje próbkę do historii.
     */
    public function collect(): void
    {
        $prefix = $this->dockerPrefix ?? '';
        if ($prefix === '') {
            return;
        }

        $now = time();
        $containers = [];
        $sample = ['t' => $now];
        foreach (self::SERVICES as $service) {
            $name = $prefix . '_' . $service;
            $ps = $this->run(['docker', 'exec', $name, 'ps', '-ww', '-eo', 'pid=,ppid=,stat=,etimes=,rss=,comm=,args=']);
            $rows = self::parsePs($ps);
            $summary = self::summary($rows);
            $containers[$service] = [
                'name' => $name,
                'available' => $ps !== '',
                'summary' => $summary,
                'rows' => array_slice($rows, 0, self::ROWS_MAX),
                'rowsTotal' => count($rows),
                'cgroup' => $this->run(['docker', 'exec', $name, 'sh', '-c', self::CGROUP_SCRIPT]),
            ];
            $sample[$service] = self::counts($rows);
        }

        $previous = $this->state->get(self::STATE_KEY) ?? [];
        $history = is_array($previous['history'] ?? null) ? $previous['history'] : [];
        $history[] = $sample;

        $this->state->put(self::STATE_KEY, [
            'updatedAt' => $now,
            'containers' => $containers,
            'history' => array_slice($history, -self::HISTORY_MAX),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function read(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->state->get(self::STATE_KEY) ?? [];

        return $data;
    }

    /**
     * Wynik „ps -eo pid=,ppid=,stat=,etimes=,rss=,comm=,args=” bez wiersza samego ps, od najstarszych.
     *
     * @return list<array{pid: int, ppid: int, stat: string, seconds: int, rssKb: int, comm: string, args: string}>
     */
    public static function parsePs(string $output): array
    {
        $rows = [];
        foreach (explode("\n", $output) as $line) {
            $fields = preg_split('#\s+#', trim($line), 7);
            if ($fields === false || count($fields) < 6 || preg_match('#^\d+$#', $fields[0]) !== 1) {
                continue;
            }
            $args = $fields[6] ?? '';
            if ($fields[5] === 'ps' && str_starts_with($args, 'ps -ww -eo')) {
                continue;
            }
            $rows[] = [
                'pid' => (int) $fields[0],
                'ppid' => (int) $fields[1],
                'stat' => $fields[2],
                'seconds' => (int) $fields[3],
                'rssKb' => (int) $fields[4],
                'comm' => $fields[5],
                'args' => mb_substr($args, 0, self::ARGS_MAX),
            ];
        }
        uasort($rows, static fn(array $a, array $b): int => $b['seconds'] <=> $a['seconds']);

        return array_values($rows);
    }

    /**
     * Procesy pogrupowane według polecenia i stanu (działa / zombie) — ile, ile osieroconych (rodzicem jest
     * proces główny kontenera), najstarszy.
     *
     * @param list<array{pid: int, ppid: int, stat: string, seconds: int, rssKb: int, comm: string, args: string}> $rows
     *
     * @return list<array{comm: string, zombie: bool, count: int, orphans: int, oldest: int, rssKb: int}>
     */
    public static function summary(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $zombie = str_starts_with($row['stat'], 'Z');
            $key = ($zombie ? 'Z ' : 'R ') . $row['comm'];
            $groups[$key] ??= ['comm' => $row['comm'], 'zombie' => $zombie, 'count' => 0, 'orphans' => 0, 'oldest' => 0, 'rssKb' => 0];
            $groups[$key]['count']++;
            $groups[$key]['orphans'] += $row['ppid'] === 1 && $row['pid'] !== 1 ? 1 : 0;
            $groups[$key]['oldest'] = max($groups[$key]['oldest'], $row['seconds']);
            $groups[$key]['rssKb'] += $row['rssKb'];
        }
        uasort($groups, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);

        return array_values($groups);
    }

    /**
     * Liczniki do historii: kompilacje w toku (timeout z kolejki uruchamiający .sh.run), działające cc1plus, zombie,
     * wszystkie procesy.
     *
     * @param list<array{pid: int, ppid: int, stat: string, seconds: int, rssKb: int, comm: string, args: string}> $rows
     *
     * @return array{jobs: int, cc1plus: int, zombies: int, procs: int}
     */
    public static function counts(array $rows): array
    {
        $counts = ['jobs' => 0, 'cc1plus' => 0, 'zombies' => 0, 'procs' => count($rows)];
        foreach ($rows as $row) {
            if (str_starts_with($row['stat'], 'Z')) {
                $counts['zombies']++;
            } elseif ($row['comm'] === 'cc1plus') {
                $counts['cc1plus']++;
            }
            if ($row['comm'] === 'timeout' && preg_match('#\.sh\.run\b#', $row['args']) === 1) {
                $counts['jobs']++;
            }
        }

        return $counts;
    }

    /**
     * @param list<string> $command
     */
    private function run(array $command): string
    {
        $process = new Process($command, null, null, null, self::TIMEOUT);
        $process->run();

        return $process->isSuccessful() ? ltrim($process->getOutput(), "\n") : '';
    }
}
