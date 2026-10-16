<?php

/**
 * GUI-Generic Builder
 * StatusCollector.php — stan kontenerów, dysku, bazy i katalogów danych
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
use function glob;
use function rtrim;
use function is_numeric;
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
