<?php

/**
 * GUI-Generic Builder
 * SchedulerTickHandler.php — co minutę: plik ustawień dla automation, stan usług i zasobów (z ostrzeżeniami) dla panelu,
 * brakujący katalog Arduino w bazie, zlecenia synchronizacji źródeł i zlecenia „uruchom teraz” z panelu,
 * wynik aktualizacji buildera z deploy/auto-update.sh i restartu usług z deploy/watchdog.sh
 * @author Goral64
 */

namespace App\Scheduler;

use App\Arduino\CoreInstaller;
use App\Deploy\AutoUpdate;
use App\Deploy\ServiceRestart;
use App\Monitoring\CompilerDiagnostics;
use App\Monitoring\ResourceCheck;
use App\Monitoring\StatusCollector;
use App\Monitoring\StatusStore;
use App\Notification\AdminNotifier;
use App\Panel\ActivityLogger;
use App\Repository\ScheduleTaskStatusRepository;
use App\Settings\SettingsProvider;
use App\Sources\SourcesSync;
use App\State\StateStore;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

use function implode;
use function mb_substr;

#[AsMessageHandler]
final class SchedulerTickHandler
{
    public const RUNTIME_DIR = CompileLimit::RUNTIME_DIR;
    public const COMPILE_ENV = CompileLimit::COMPILE_ENV;
    private const RESOURCE_WARNING_INTERVAL = 3600;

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
        private readonly AutoUpdate $autoUpdate,
        private readonly ServiceRestart $serviceRestart,
        private readonly ActivityLogger $activity,
        private readonly AdminNotifier $notifier,
        private readonly ResourceCheck $resourceCheck,
        private readonly CompilerDiagnostics $diagnostics,
    ) {}

    public function __invoke(SchedulerTick $message): void
    {
        $this->settings->reset();
        $this->state->reset();
        $this->compileLimit->write();
        $this->writeStatus();
        $this->writeDiagnostics();
        $this->recordUpdateResult();
        $this->recordRestartResult();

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
     * Wynik aktualizacji buildera wykonanej na hoście — do stanu zadania builder_update, dziennika i poczty
     * (zlecający zwykle nie ma dostępu do serwera, więc wiadomość także po udanej aktualizacji).
     */
    private function recordUpdateResult(): void
    {
        if (!$this->settings->isDatabaseAvailable()) {
            return;
        }
        $result = $this->autoUpdate->takeResult();
        if ($result === null) {
            return;
        }

        $message = $result['message'] . "\n\n" . $result['log'];
        $status = $this->statuses->get('builder_update');
        $status->finish($result['ok'], mb_substr($message, 0, 4000), $result['duration_ms']);
        $this->statuses->save($status);

        $this->activity->log($result['ok'] ? 'builder.updated' : 'builder.update_failed', $result['id'], $result['message'], $result['actor']);
        $this->notifier->notify(
            ($result['ok'] ? 'Aktualizacja buildera: ' : 'Błąd aktualizacji buildera: ') . $result['message'],
            "Zlecenie: {$result['id']}\nZlecił: {$result['actor']}\n\n{$result['log']}",
        );
    }

    /**
     * Wynik restartu usług wykonanego na hoście (zlecenie z panelu albo strażnik) — do dziennika i poczty.
     */
    private function recordRestartResult(): void
    {
        if (!$this->settings->isDatabaseAvailable()) {
            return;
        }
        $result = $this->serviceRestart->takeResult();
        if ($result === null) {
            return;
        }

        $details = $result['message'] . ($result['reason'] !== '' ? ' (' . $result['reason'] . ')' : '');
        $this->activity->log($result['ok'] ? 'services.restarted' : 'services.restart_failed', $result['id'] !== '' ? $result['id'] : null, $details, $result['actor']);
        $this->notifier->notify(
            ($result['ok'] ? 'Restart usług kompilacji: ' : 'Błąd restartu usług kompilacji: ') . $details,
            "Zlecenie: " . ($result['id'] !== '' ? $result['id'] : '—') . "\nZlecił: {$result['actor']}\n\n{$result['log']}",
        );
    }

    /**
     * Procesy w kontenerach kompilacji dla strony Diagnostyka w panelu.
     */
    private function writeDiagnostics(): void
    {
        try {
            $this->diagnostics->collect();
        } catch (\Throwable) {
            // Jak stan usług — informacja pomocnicza
        }
    }

    /**
     * Stan usług, dysku i bazy dla strony monitoringu w panelu (panel nie ma dostępu do Dockera).
     * Rozmiary katalogów danych liczone najwyżej raz na godzinę — „du” po katalogu firmware jest kosztowne.
     */
    private function writeStatus(): void
    {
        try {
            $system = $this->status->system();
            $warnings = $this->resourceCheck->warnings(
                $system,
                $this->settings->getInt('compile.jobs'),
                $this->settings->getInt('compile.max_parallel'),
                $this->settings->getInt('compile.max_total'),
            );
            $this->statusStore->write(
                $this->status->containers(),
                $this->status->disk(),
                $this->status->databaseBytes(),
                $this->statusStore->sizesExpired() ? $this->status->dataDirSizes() : null,
                $system,
                $warnings,
            );
            // Powiadomienie najwyżej raz na godzinę
            if ($warnings !== [] && !$this->statusStore->warnedWithin(self::RESOURCE_WARNING_INTERVAL)) {
                $this->statusStore->markWarned();
                $this->activity->log('monitoring.resources', null, implode("\n", $warnings), TaskRunner::SCHEDULE_ACTOR);
                $this->notifier->notify('Zasoby serwera buildera', implode("\n\n", $warnings) . "\n\nSzczegóły: panel, Monitoring.");
            }
        } catch (\Throwable) {
            // Stan jest informacją pomocniczą — jego brak nie może przerwać pozostałych zadań tiku
        }
    }

}
