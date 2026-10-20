<?php

/**
 * GUI-Generic Builder
 * TaskRunner.php — uruchamianie zadania harmonogramu jako osobnego procesu konsoli
 *
 * Osobny proces zamiast wykonania w workerze: stary kod trzyma dane w stałych i statycznych
 * pamięciach podręcznych, które w długo działającym workerze byłyby nieaktualne.
 *
 * @author Goral64
 */

namespace App\Scheduler;

use App\Notification\AdminNotifier;
use App\Panel\ActivityLogger;
use App\Repository\ScheduleTaskStatusRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

use function array_slice;
use function explode;
use function hrtime;
use function implode;
use function intdiv;
use function mb_substr;
use function preg_replace;
use function trim;

final class TaskRunner
{
    public const SCHEDULE_ACTOR = 'harmonogram';

    private const TIMEOUT = 1800;
    private const MESSAGE_LINES = 25;

    public function __construct(
        private readonly TaskRegistry $registry,
        private readonly ScheduleTaskStatusRepository $statuses,
        private readonly ActivityLogger $activity,
        private readonly AdminNotifier $notifier,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {}

    public function run(string $task, string $actor = self::SCHEDULE_ACTOR): bool
    {
        $command = $this->registry->command($task);
        if ($task === 'sources_sync' || $task === 'builder_update') {
            $command[] = '--actor=' . $actor;
        }

        $status = $this->statuses->get($task);
        $status->start($actor);
        $this->statuses->save($status);

        $started = hrtime(true);
        $process = new Process(['php', 'bin/console', ...$command, '--no-interaction'], $this->projectDir, null, null, self::TIMEOUT);
        try {
            $process->run();
            $ok = $process->isSuccessful();
            $output = $process->getOutput() . "\n" . $process->getErrorOutput();
        } catch (\Throwable $e) {
            $ok = false;
            $output = $e->getMessage();
        }
        $message = $this->summarize($output);

        $status->finish($ok, $message, intdiv(hrtime(true) - $started, 1_000_000));
        $this->statuses->save($status);

        if (!$ok) {
            $this->activity->log('schedule.failed', $task, $message, $actor);
            $this->notifier->notify("Błąd zadania harmonogramu: {$task}", "Uruchomił: {$actor}\nPolecenie: " . implode(' ', $command) . "\n\n{$message}");
        }

        return $ok;
    }

    /**
     * Ostatnie linie wyniku bez ramek tabel i pustych linii.
     */
    private function summarize(string $output): string
    {
        $lines = [];
        foreach (explode("\n", $output) as $line) {
            $line = trim((string) preg_replace('/\s+/', ' ', $line));
            if ($line !== '' && preg_replace('/[-=\s]/', '', $line) !== '') {
                $lines[] = $line;
            }
        }

        return mb_substr(implode("\n", array_slice($lines, -self::MESSAGE_LINES)), 0, 4000);
    }
}
