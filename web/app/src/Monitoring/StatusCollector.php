<?php

/**
 * GUI-Generic Builder
 * StatusCollector.php — stan kontenerów, dysku, bazy, katalogów danych i zasobów serwera
 * Wymaga dostępu do Dockera — działa w kontenerze scheduler.
 * @author Goral64
 */

namespace App\Monitoring;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

use function array_filter;
use function array_map;
use function disk_free_space;
use function disk_total_space;
use function explode;
use function file_get_contents;
use function preg_match;
use function preg_match_all;
use function substr_count;
use function glob;
use function rtrim;
use function is_numeric;
use function max;
use function min;
use function trim;

use const GLOB_ONLYDIR;

final class StatusCollector
{
    private const TIMEOUT = 60;

    /** Katalogi danych, których rozmiar pokazuje panel; „bv*” to wszystkie wersje buildera razem */
    private const MEASURED_DIRS = ['bv*', 'metas', 'symlinks', 'github', 'code', 'generated', 'downloaded'];

    public function __construct(
        #[Autowire('%env(default::DOCKER_PREFIX)%')]
        private readonly ?string $dockerPrefix,
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
        private readonly ?Connection $connection = null,
    ) {}

    /**
     * Stan kontenerów projektu (wg etykiety Compose — nie łapie drugiej wersji buildera).
     *
     * @return list<ContainerState>
     */
    public function containers(): array
    {
        $project = $this->dockerPrefix ?? '';
        if ($project === '') {
            return [];
        }

        $names = $this->run(['docker', 'ps', '-a', '--filter', 'label=com.docker.compose.project=' . $project, '--format', '{{.Names}}']);
        $names = array_filter(array_map(trim(...), explode("\n", $names)));
        if ($names === []) {
            return [];
        }

        $format = '{{.Name}}|{{.State.Status}}|{{.State.StartedAt}}|{{.RestartCount}}|{{index .Config.Labels "com.docker.compose.service"}}';
        $output = $this->run(['docker', 'inspect', '--format', $format, ...$names]);

        $states = [];
        foreach (explode("\n", $output) as $line) {
            $state = ContainerState::fromInspectLine($line);
            if ($state !== null) {
                $states[] = $state;
            }
        }

        return $states;
    }

    /**
     * Zasoby serwera: rdzenie, obciążenie, pamięć, liczba wątków (cały serwer, z /proc — w kontenerze bez lxcfs to
     * wartości hosta) i liczba procesów kompilatora (cc1plus) oraz zombie w kontenerach kompilacji tego buildera.
     *
     * @return array{cpus: int, load: list<float>, memTotal: int, memAvailable: int, threads: int, threadsMax: int, compilers: int, zombies: int}
     */
    public function system(): array
    {
        $loadavg = (string) @file_get_contents('/proc/loadavg');
        $meminfo = (string) @file_get_contents('/proc/meminfo');
        $load = [0.0, 0.0, 0.0];
        $threads = 0;
        // „0.52 0.58 0.59 3/1186 785” — czwarte pole: działające/wszystkie wątki
        if (preg_match('#^(\S+) (\S+) (\S+) \d+/(\d+)#', $loadavg, $m) === 1) {
            $load = [(float) $m[1], (float) $m[2], (float) $m[3]];
            $threads = (int) $m[4];
        }
        $memory = [];
        if (preg_match_all('#^(MemTotal|MemAvailable):\s+(\d+) kB#m', $meminfo, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $memory[$match[1]] = (int) $match[2] * 1024;
            }
        }
        $threadsMax = (int) trim((string) @file_get_contents('/proc/sys/kernel/threads-max'));
        $pidMax = (int) trim((string) @file_get_contents('/proc/sys/kernel/pid_max'));

        // Działające cc1plus osobno od zombie (procesy zakończone, których nikt nie sprzątnął — każdy zajmuje miejsce
        // w limicie procesów kontenera i serwera)
        $compilers = 0;
        $zombies = 0;
        foreach (['arduino_cli', 'platformio'] as $service) {
            if (($this->dockerPrefix ?? '') !== '') {
                $ps = $this->run(['docker', 'exec', $this->dockerPrefix . '_' . $service, 'ps', '-eo', 'stat=,comm=']);
                $compilers += preg_match_all('#^\s*[^Z\s]\S*\s+cc1plus$#m', $ps);
                $zombies += preg_match_all('#^\s*Z#m', $ps);
            }
        }

        return [
            'cpus' => (int) preg_match_all('#^processor\s*:#m', (string) @file_get_contents('/proc/cpuinfo')),
            'load' => $load,
            'memTotal' => $memory['MemTotal'] ?? 0,
            'memAvailable' => $memory['MemAvailable'] ?? 0,
            'threads' => $threads,
            'threadsMax' => $pidMax > 0 && $threadsMax > 0 ? min($threadsMax, $pidMax) : max($threadsMax, $pidMax),
            'compilers' => $compilers,
            'zombies' => $zombies,
        ];
    }

    /**
     * Miejsce na dysku z danymi aplikacji.
     *
     * @return array{total: int, free: int, usedPercent: int}
     */
    public function disk(): array
    {
        $total = @disk_total_space($this->dataDir);
        $free = @disk_free_space($this->dataDir);
        if ($total === false || $free === false || $total <= 0) {
            return ['total' => 0, 'free' => 0, 'usedPercent' => 0];
        }

        return [
            'total' => (int) $total,
            'free' => (int) $free,
            'usedPercent' => (int) round(($total - $free) / $total * 100),
        ];
    }

    /**
     * Rozmiar bazy danych w bajtach (dane + indeksy).
     */
    public function databaseBytes(): int
    {
        if ($this->connection === null) {
            return 0;
        }

        try {
            $value = $this->connection->fetchOne(
                'SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()',
            );

            return is_numeric($value) ? (int) $value : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Rozmiary katalogów danych — liczone przez „du”, więc wywoływane rzadziej niż raz na minutę.
     *
     * @return array<string, int>
     */
    public function dataDirSizes(): array
    {
        $sizes = [];
        foreach (self::MEASURED_DIRS as $name) {
            $label = rtrim($name, '*');
            $total = 0;
            // Wzorzec (np. bv*) sumuje wszystkie pasujące katalogi — firmware leży w bv6.1, bv6.0…
            foreach (glob($this->dataDir . '/' . $name, GLOB_ONLYDIR) ?: [] as $path) {
                $total += $this->directoryBytes($path);
            }
            $sizes[$label] = $total;
        }

        return $sizes;
    }

    private function directoryBytes(string $path): int
    {
        $process = new Process(['du', '-sb', $path], null, null, null, self::TIMEOUT);
        $process->run();
        if (!$process->isSuccessful()) {
            return 0;
        }
        $value = explode("\t", trim($process->getOutput()))[0];

        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * @param list<string> $command
     */
    private function run(array $command): string
    {
        $process = new Process($command, null, null, null, self::TIMEOUT);
        $process->run();

        return $process->isSuccessful() ? $process->getOutput() : '';
    }
}
