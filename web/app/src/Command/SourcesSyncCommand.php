<?php

/**
 * GUI-Generic Builder
 * SourcesSyncCommand.php — synchronizacja repozytoriów GUI-Generic (dawniej init.sh)
 * @author Goral64
 */

namespace App\Command;

use App\Notification\AdminNotifier;
use App\Panel\ActivityLogger;
use App\Sources\SourcesSync;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function array_map;
use function sleep;
use function time;

#[AsCommand(
    name: 'app:sources:sync',
    description: 'Klonuje i aktualizuje repozytoria GUI-Generic według ustawień github.*',
)]
class SourcesSyncCommand extends Command
{
    public function __construct(
        private readonly SourcesSync $sync,
        private readonly ActivityLogger $activity,
        private readonly AdminNotifier $notifier,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('if-requested', null, InputOption::VALUE_NONE, 'Wykonaj tylko, jeśli jest zlecenie (panel, start kontenerów) — wywołanie z crona automation')
            ->addOption('actor', null, InputOption::VALUE_REQUIRED, 'Kto uruchamia (do dziennika)', ActivityLogger::CONSOLE_ACTOR)
            ->addOption('wait-idle', null, InputOption::VALUE_REQUIRED, 'Czekaj maks. tyle sekund na koniec kompilacji; potem odłóż synchronizację (nowe zlecenie)');
    }

    private function waitForIdle(int $seconds): bool
    {
        $deadline = time() + $seconds;
        while ($this->sync->compilationInProgress()) {
            if (time() >= $deadline) {
                return false;
            }
            sleep(10);
        }

        return true;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var string $actor */
        $actor = $input->getOption('actor');

        if ($input->getOption('if-requested')) {
            $requested = $this->sync->takeRequest();
            if ($requested === null) {
                return Command::SUCCESS;
            }
            $actor = $requested !== '' ? $requested : $actor;
            $io->text("Zlecenie synchronizacji od: {$actor}");
        }

        /** @var string|null $waitIdle */
        $waitIdle = $input->getOption('wait-idle');
        if ($waitIdle !== null && !$this->waitForIdle((int) $waitIdle)) {
            // Synchronizacja podmienia pliki używane przez kompilację — ponowna próba przy kolejnym sprawdzeniu zleceń
            $this->sync->request($actor);
            $io->warning("Trwa kompilacja — synchronizacja odłożona (zlecenie ponowione dla: {$actor})");

            return Command::SUCCESS;
        }

        $report = $this->sync->sync($actor);
        $io->table(
            ['Repozytorium', 'Wynik', 'Szczegóły'],
            array_map(static fn($result): array => [$result->name, $result->ok ? 'OK' : 'BŁĄD', $result->message], $report->results),
        );

        $this->activity->log(
            $report->isSuccessful() ? 'sources.sync' : 'sources.sync_failed',
            null,
            $report->summary(),
            $actor,
        );

        if (!$report->isSuccessful()) {
            $this->notifier->notify('Błąd synchronizacji źródeł GUI-Generic', "Uruchomił: {$actor}\n\n" . $report->summary());
            $io->error('Synchronizacja źródeł nie powiodła się');

            return Command::FAILURE;
        }
        $io->success('Źródła GUI-Generic zsynchronizowane');

        return Command::SUCCESS;
    }
}
