<?php

/**
 * GUI-Generic Builder
 * ContainerState.php — stan pojedynczego kontenera projektu
 * @author Goral64
 */

namespace App\Monitoring;

use function count;
use function explode;
use function ltrim;
use function str_starts_with;
use function trim;

final readonly class ContainerState
{
    public function __construct(
        public string $name,
        public string $service,
        public string $status,
        public ?string $startedAt,
        public int $restarts,
    ) {}

    /**
     * Kontener „init” kończy pracę po wykonaniu zadania — zakończenie kodem 0 jest poprawne.
     */
    public function isHealthy(): bool
    {
        return $this->status === 'running' || $this->service === 'init';
    }

    /**
     * @return array{name: string, service: string, status: string, startedAt: string|null, restarts: int, healthy: bool}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'service' => $this->service,
            'status' => $this->status,
            'startedAt' => $this->startedAt,
            'restarts' => $this->restarts,
            'healthy' => $this->isHealthy(),
        ];
    }

    /**
     * Wiersz z „docker inspect --format” w postaci: /nazwa|stan|data startu|restarty|usługa
     */
    public static function fromInspectLine(string $line): ?self
    {
        $parts = explode('|', trim($line));
        if (count($parts) < 5 || $parts[0] === '') {
            return null;
        }

        return new self(
            ltrim($parts[0], '/'),
            $parts[4],
            $parts[1],
            $parts[2] === '' || str_starts_with($parts[2], '0001-01-01') ? null : $parts[2],
            (int) $parts[3],
        );
    }
}
