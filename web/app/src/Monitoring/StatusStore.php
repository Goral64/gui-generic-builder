<?php

/**
 * GUI-Generic Builder
 * StatusStore.php — stan usług dla panelu (tabela app_state, dawniej runtime/status.json)
 * Zapisuje scheduler (ma dostęp do Dockera), czyta panel w kontenerze web.
 * @author Goral64
 */

namespace App\Monitoring;

use App\State\StateStore;

use function array_map;
use function is_int;
use function time;

final class StatusStore
{
    /** Rozmiary katalogów liczone są najwyżej raz na godzinę — „du” po katalogu firmware jest kosztowne */
    public const SIZES_TTL = 3600;

    public function __construct(
        private readonly StateStore $state,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function read(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->state->get(StateStore::RUNTIME_STATUS) ?? [];

        return $data;
    }

    /**
     * @param list<ContainerState>   $containers
     * @param array{total: int, free: int, usedPercent: int} $disk
     * @param array<string, int>|null $dataDirSizes null = zachowaj poprzedni pomiar
     * @param array<string, mixed>|null $system zasoby serwera (StatusCollector::system())
     * @param list<string> $warnings ostrzeżenia ResourceCheck
     */
    public function write(array $containers, array $disk, int $databaseBytes, ?array $dataDirSizes, ?array $system = null, array $warnings = []): void
    {
        $previous = $this->read();
        $now = time();

        $data = [
            'updatedAt' => $now,
            'containers' => array_map(static fn(ContainerState $state): array => $state->toArray(), $containers),
            'disk' => $disk,
            'databaseBytes' => $databaseBytes,
            'dataDirSizes' => $dataDirSizes ?? ($previous['dataDirSizes'] ?? []),
            'dataDirSizesAt' => $dataDirSizes !== null ? $now : ($previous['dataDirSizesAt'] ?? null),
            'system' => $system,
            'warnings' => $warnings,
            'warnedAt' => $previous['warnedAt'] ?? null,
        ];

        $this->state->put(StateStore::RUNTIME_STATUS, $data);
    }

    /**
     * Czy w ciągu ostatnich $seconds sekund wysłano powiadomienie o zasobach.
     */
    public function warnedWithin(int $seconds): bool
    {
        $warnedAt = $this->read()['warnedAt'] ?? null;

        return is_int($warnedAt) && $warnedAt > time() - $seconds;
    }

    public function markWarned(): void
    {
        $data = $this->read();
        $data['warnedAt'] = time();
        $this->state->put(StateStore::RUNTIME_STATUS, $data);
    }

    /**
     * Czy rozmiary katalogów wymagają ponownego przeliczenia.
     */
    public function sizesExpired(): bool
    {
        $measuredAt = $this->read()['dataDirSizesAt'] ?? null;

        return !is_int($measuredAt) || $measuredAt < time() - self::SIZES_TTL;
    }
}
