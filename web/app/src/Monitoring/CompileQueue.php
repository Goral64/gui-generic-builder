<?php

/**
 * GUI-Generic Builder
 * CompileQueue.php — bieżąca kolejka kompilacji odczytana z plików zleceń
 * Kolejką steruje automation; panel tylko ją pokazuje.
 * @author Goral64
 */

namespace App\Monitoring;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function file_exists;
use function filemtime;
use function glob;
use function str_replace;
use function usort;

final class CompileQueue
{
    public function __construct(
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    /**
     * Zlecenia w kolejce: najpierw wykonywane, potem oczekujące, na końcu testowe.
     *
     * @return list<QueuedBuild>
     */
    public function items(): array
    {
        $items = [];
        foreach (glob($this->dataDir . '/*bv*.sh*') ?: [] as $path) {
            $time = filemtime($path);
            $item = QueuedBuild::fromFile($path, $time === false ? 0 : $time);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        $order = [QueuedBuild::STATE_RUNNING => 0, QueuedBuild::STATE_WAITING => 1, QueuedBuild::STATE_TEST => 2];
        usort($items, static function (QueuedBuild $a, QueuedBuild $b) use ($order): int {
            return [$order[$a->state], $a->queuedAt] <=> [$order[$b->state], $b->queuedAt];
        });

        return $items;
    }

    /**
     * Stan zlecenia danej wersji w kolejce: running / waiting / test albo null, gdy zlecenia nie ma.
     * Plik zlecenia nazywa się jak ścieżka wersji z „_” zamiast „/” (tak zapisuje go arduino_cli\Build).
     */
    public function stateForPath(string $versionPath): ?string
    {
        if ($versionPath === '') {
            return null;
        }
        $base = $this->dataDir . '/' . str_replace('/', '_', $versionPath) . '.sh';

        return match (true) {
            file_exists($base . '.run') => QueuedBuild::STATE_RUNNING,
            file_exists($base) => QueuedBuild::STATE_WAITING,
            file_exists($base . '.test') => QueuedBuild::STATE_TEST,
            default => null,
        };
    }

    /**
     * Liczba zleceń w każdym stanie.
     *
     * @return array{running: int, waiting: int, test: int}
     */
    public function counts(): array
    {
        $running = 0;
        $waiting = 0;
        $test = 0;
        foreach ($this->items() as $item) {
            match ($item->state) {
                QueuedBuild::STATE_RUNNING => $running++,
                QueuedBuild::STATE_TEST => $test++,
                default => $waiting++,
            };
        }

        return ['running' => $running, 'waiting' => $waiting, 'test' => $test];
    }
}
