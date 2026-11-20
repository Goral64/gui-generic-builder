<?php

/**
 * GUI-Generic Builder
 * StatusController.php — strona główna panelu: stan aplikacji i akcje
 * @author Goral64
 */

namespace App\Controller\Panel;

use App\EspWebTools\EspWebToolsVersion;
use App\Notification\AdminNotifier;
use App\Deploy\AutoUpdate;
use App\Deploy\ServiceRestart;
use App\Panel\ActivityLogger;
use App\Panel\ModeVersions;
use App\Arduino\CoreInstaller;
use App\Panel\PanelDiagnostics;
use App\Repository\AdminActivityRepository;
use App\Repository\AdminUserRepository;
use App\Repository\ScheduleTaskStatusRepository;
use App\Settings\SettingsProvider;
use App\Sources\SourcesSync;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class StatusController extends AbstractController
{
    public function __construct(
        private readonly SettingsProvider $settings,
        private readonly PanelDiagnostics $diagnostics,
        private readonly CoreInstaller $coreInstaller,
        private readonly ActivityLogger $activity,
        private readonly AdminNotifier $notifier,
        private readonly AdminActivityRepository $activityRepository,
        private readonly AdminUserRepository $users,
        private readonly SourcesSync $sources,
        private readonly EspWebToolsVersion $espWebTools,
        private readonly ModeVersions $modeVersions,
        private readonly ScheduleTaskStatusRepository $statuses,
        private readonly AutoUpdate $autoUpdate,
        private readonly ServiceRestart $serviceRestart,
    ) {}

    /**
     * Strona startowa panelu — Monitoring (pierwsza zakładka).
     */
    #[Route('', name: 'panel_home', methods: ['GET'])]
    public function home(): RedirectResponse
    {
        return $this->redirectToRoute('panel_monitoring');
    }

    #[Route('/stan', name: 'panel_status', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('panel/status.html.twig', [
            'versions' => $this->modeVersions->overview(),
            'espWebTools' => $this->espWebTools->details(),
            'phpVersion' => \PHP_VERSION,
            'cores' => $this->coreInstaller->overview(),
            'problems' => $this->settings->problems(),
            'databaseAvailable' => $this->settings->isDatabaseAvailable(),
            'maintenance' => $this->settings->getBool('builder.maintenance'),
            'notificationsEnabled' => $this->notifier->isEnabled(),
            'activeAccounts' => $this->users->countActive(),
            'recent' => $this->activityRepository->findLatest(10),
            'sourcesStatus' => $this->sources->lastStatus(),
            'sourcesRequest' => $this->sources->pendingRequest(),
            'suplaDeviceVersions' => $this->sources->suplaDeviceVersions(),
            'sourceModes' => $this->sources->modes(),
            'updateRunnerAlive' => $this->autoUpdate->runnerAlive(),
            'updateProgress' => $this->autoUpdate->progress(),
            'updateRequested' => $this->statuses->get('builder_update')->getRequestedAt(),
            'restartPending' => $this->serviceRestart->pendingSince(),
        ]);
    }

    #[Route('/akcje/{action}', name: 'panel_action', methods: ['POST'])]
    public function action(string $action, Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('panel_action', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Nieprawidłowy token formularza — spróbuj ponownie.');

            return $this->redirectToRoute('panel_status');
        }

        match ($action) {
            'mail-test' => $this->runMailTest(),
            'github-test' => $this->runGithubTest(),
            'maintenance' => $this->toggleMaintenance($request->request->getBoolean('enabled')),
            'sources-sync' => $this->requestSourcesSync(),
            'builder-update' => $this->requestBuilderUpdate(),
            'services-restart' => $this->requestServicesRestart(),
            default => $this->addFlash('error', 'Nieznana akcja.'),
        };

        return $this->redirectToRoute('panel_status');
    }

    private function runMailTest(): void
    {
        $result = $this->diagnostics->testMail();
        $this->activity->log('panel.mail_test', null, $result['message']);
        $this->addFlash($result['ok'] ? 'success' : 'error', 'Test poczty: ' . $result['message']);
    }

    private function runGithubTest(): void
    {
        $result = $this->diagnostics->testGithub();
        $this->activity->log('panel.github_test', null, $result['message']);
        $this->addFlash($result['ok'] ? 'success' : 'error', 'Test GitHuba: ' . $result['message']);
    }

    private function requestSourcesSync(): void
    {
        $this->sources->request($this->activity->currentActor());
        $this->activity->log('panel.sources_sync');
        $this->addFlash('success', 'Zlecono synchronizację źródeł — automation wykona ją w ciągu minuty. Wynik pojawi się na tej stronie.');
    }

    /**
     * To samo co „Uruchom teraz” zadania builder_update w harmonogramie: zlecenie dla deploy/auto-update.sh na hoście.
     */
    private function requestBuilderUpdate(): void
    {
        $status = $this->statuses->get('builder_update');
        $status->request($this->activity->currentActor());
        $this->statuses->save($status);
        $this->activity->log('panel.schedule_run', 'builder_update');
        $this->addFlash('success', 'Zlecono aktualizację buildera — scheduler przekaże ją skryptowi na serwerze w ciągu minuty. Postęp i wynik: Harmonogram.');
    }

    /**
     * Awaryjny restart usług kompilacji. Zlecenie zapisuje panel, bez schedulera (w awarii zwykle stoi);
     * wykonuje je deploy/watchdog.sh na hoście.
     */
    private function requestServicesRestart(): void
    {
        $id = $this->serviceRestart->request($this->activity->currentActor());
        $this->activity->log('services.restart_requested', $id);
        $this->addFlash('success', 'Zlecono restart usług kompilacji — skrypt na serwerze wykona go w ciągu minuty. Wynik pojawi się w ostatnich działaniach.');
    }

    private function toggleMaintenance(bool $enabled): void
    {
        $this->settings->set('builder.maintenance', $enabled ? '1' : '0');
        $this->activity->log($enabled ? 'panel.maintenance_on' : 'panel.maintenance_off');
        $this->notifier->notify(
            'Przerwa techniczna ' . ($enabled ? 'włączona' : 'wyłączona'),
            'Przerwę techniczną ' . ($enabled ? 'włączył' : 'wyłączył') . ' ' . $this->activity->currentActor() . '.',
        );
        $this->addFlash('success', 'Przerwa techniczna ' . ($enabled ? 'włączona.' : 'wyłączona.'));
    }
}
