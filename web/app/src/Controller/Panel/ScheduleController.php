<?php

/**
 * GUI-Generic Builder
 * ScheduleController.php — harmonogram zadań: stan, następne terminy, „uruchom teraz”
 * @author Goral64
 */

namespace App\Controller\Panel;

use App\Deploy\AutoUpdate;
use App\Panel\ActivityLogger;
use App\Repository\ScheduleTaskStatusRepository;
use App\Scheduler\MaintenanceSchedule;
use App\Scheduler\SchedulerTickHandler;
use App\Scheduler\TaskRegistry;
use App\Settings\SettingsProvider;
use Cron\CronExpression;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function filemtime;
use function is_file;
use function time;

class ScheduleController extends AbstractController
{
    // Scheduler zapisuje plik runtime co minutę — dłuższa przerwa oznacza, że nie działa
    private const ALIVE_SECONDS = 180;

    public function __construct(
        private readonly TaskRegistry $registry,
        private readonly ScheduleTaskStatusRepository $statuses,
        private readonly SettingsProvider $settings,
        private readonly ActivityLogger $activity,
        private readonly AutoUpdate $autoUpdate,
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    #[Route('/harmonogram', name: 'panel_schedule', methods: ['GET'])]
    public function index(): Response
    {
        $statuses = $this->statuses->allByTask();
        $timezone = new DateTimeZone(MaintenanceSchedule::TIMEZONE);
        $tasks = [];
        foreach ($this->registry->tasks() as $task) {
            $key = $this->registry->settingKey($task);
            $cron = $this->settings->get($key);
            $next = null;
            if ($cron !== '' && CronExpression::isValidExpression($cron)) {
                $next = DateTimeImmutable::createFromMutable((new CronExpression($cron))->getNextRunDate('now', 0, false, $timezone->getName()));
            }
            $tasks[] = [
                'key' => $task,
                'label' => $this->settings->catalog()->get($key)->label,
                'cron' => $cron,
                'next' => $next,
                'status' => $statuses[$task] ?? null,
            ];
        }

        $tick = $this->dataDir . '/' . SchedulerTickHandler::RUNTIME_DIR . '/' . SchedulerTickHandler::COMPILE_ENV;
        $lastTick = is_file($tick) ? (int) filemtime($tick) : null;

        return $this->render('panel/schedule.html.twig', [
            'tasks' => $tasks,
            'lastTick' => $lastTick,
            'alive' => $lastTick !== null && time() - $lastTick < self::ALIVE_SECONDS,
            'updateRunnerAlive' => $this->autoUpdate->runnerAlive(),
            'updateProgress' => $this->autoUpdate->progress(),
        ]);
    }

    #[Route('/harmonogram/uruchom/{task}', name: 'panel_schedule_run', methods: ['POST'])]
    public function run(string $task, Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('panel_schedule', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Nieprawidłowy token formularza — spróbuj ponownie.');

            return $this->redirectToRoute('panel_schedule');
        }
        if (!$this->registry->has($task)) {
            $this->addFlash('error', 'Nieznane zadanie.');

            return $this->redirectToRoute('panel_schedule');
        }

        $status = $this->statuses->get($task);
        $status->request($this->activity->currentActor());
        $this->statuses->save($status);
        $this->activity->log('panel.schedule_run', $task);
        $this->addFlash('success', "Zlecono zadanie {$task} — scheduler wykona je w ciągu minuty.");

        return $this->redirectToRoute('panel_schedule');
    }
}
