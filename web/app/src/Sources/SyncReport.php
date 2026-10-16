<?php

/**
 * GUI-Generic Builder
 * SyncReport.php — wynik całej synchronizacji źródeł
 * @author Goral64
 */

namespace App\Sources;

use DateTimeImmutable;

use function array_filter;
use function array_map;
use function array_values;
use function implode;

final readonly class SyncReport
{
    /**
     * @param list<SyncResult> $results
     */
    public function __construct(
        public array $results,
        public string $actor,
        public DateTimeImmutable $finishedAt,
    ) {}

    public function isSuccessful(): bool
    {
        return $this->failures() === [];
    }

    /**
     * @return list<SyncResult>
     */
    public function failures(): array
    {
        return array_values(array_filter($this->results, static fn(SyncResult $result): bool => !$result->ok));
    }

    public function summary(): string
    {
        return implode("\n", array_map(
            static fn(SyncResult $result): string => ($result->ok ? 'OK  ' : 'BŁĄD') . " {$result->name}: {$result->message}",
            $this->results,
        ));
    }

    /**
     * @return array{finished_at: string, actor: string, ok: bool, results: list<array{name: string, ok: bool, message: string}>}
     */
    public function toArray(): array
    {
        return [
            'finished_at' => $this->finishedAt->format('Y-m-d H:i:s'),
            'actor' => $this->actor,
            'ok' => $this->isSuccessful(),
            'results' => array_map(
                static fn(SyncResult $result): array => ['name' => $result->name, 'ok' => $result->ok, 'message' => $result->message],
                $this->results,
            ),
        ];
    }
}
