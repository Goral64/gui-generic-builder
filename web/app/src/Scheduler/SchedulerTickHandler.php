<?php

/**
 * GUI-Generic Builder
 * SchedulerTickHandler.php — co minutę: plik ustawień dla automation, stan usług dla panelu,
 * brakujący katalog Arduino w bazie, zlecenia synchronizacji źródeł i zlecenia „uruchom teraz” z panelu
 * @author Goral64
 */

namespace App\Scheduler;

use App\Arduino\CoreInstaller;
use App\Monitoring\StatusCollector;
use App\Monitoring\StatusStore;
use App\Repository\ScheduleTaskStatusRepository;
use App\Settings\SettingsProvider;
use App\Sources\SourcesSync;
use App\State\StateStore;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;


#[AsMessageHandler]
final class SchedulerTickHandler
{
    public const RUNTIME_DIR = CompileLimit::RUNTIME_DIR;
    public const COMPILE_ENV = CompileLimit::COMPILE_ENV;

    public function __construct(
        private readonly TaskRunner $runner,
        private readonly TaskRegistry $registry,
        private readonly ScheduleTaskStatusRepository $statuses,
        private readonly SettingsProvider $settings,
        private readonly SourcesSync $sources,
        private readonly StatusCollector $status,
        private readonly StatusStore $statusStore,
        private readonly StateStore $state,
        private readonly CompileLimit $compileLimit,
        private readonly CoreInstaller $coreInstaller,
    ) {}

    public function __invoke(SchedulerTick $message): void
    {
        $this->settings->reset();
        $this->state->reset();
        $this->compileLimit->write();
        $this->writeStatus();

        // Pierwsze uruchomienie (świeża instalacja, wdrożenie P1) — katalogu Arduino nie ma jeszcze w bazie
        $catalog = ['make_cores' => StateStore::ARDUINO_CORES, 'make_boards' => StateStore::ARDUINO_BOARDS];
        foreach ($catalog as $task => $state) {
            if ($this->settings->isDatabaseAvailable() && $this->state->fromDatabase($state) === null) {
                $this->runner->run($task, 'brak ' . $state . ' w bazie');
            }
        }

        // Wybrane w panelu wersje rdzeni, np. po utworzeniu nowego wolumenu arduino_data z obrazu (wersje z .env)
        if ($this->settings->isDatabaseAvailable() && $this->coreInstaller->shouldAutoInstall()) {
            $this->runner->run('install_cores');
        }

        $actor = $this->sources->takeRequest();
        if ($actor !== null) {
            $this->runner->run('sources_sync', $actor !== '' ? $actor : TaskRunner::SCHEDULE_ACTOR);
        }

        foreach ($this->statuses->findRequested() as $status) {
            $requestedBy = $status->getRequestedBy() ?? TaskRunner::SCHEDULE_ACTOR;
            $status->clearRequest();
            $this->statuses->save($status);
            if ($this->registry->has($status->getTask())) {
                $this->runner->run($status->getTask(), $requestedBy);
            }
        }
    }

    /**
     * Stan usług, dysku i bazy dla strony monitoringu w panelu (panel nie ma dostępu do Dockera).
     * Rozmiary katalogów danych liczone najwyżej raz na godzinę — „du” po katalogu firmware jest kosztowne.
     */
    private function writeStatus(): void
    {
        try {
            $this->statusStore->write(
                $this->status->containers(),
                $this->status->disk(),
                $this->status->databaseBytes(),
                $this->statusStore->sizesExpired() ? $this->status->dataDirSizes() : null,
            );
        } catch (\Throwable) {
            // Stan jest informacją pomocniczą — jego brak nie może przerwać pozostałych zadań tiku
        }
    }

}
