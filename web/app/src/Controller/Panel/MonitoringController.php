<?php

/**
 * GUI-Generic Builder
 * MonitoringController.php — kompilacje, stan usług i aktualizacje źródeł
 * Strona odświeża dane co 30 s przez osobną trasę zwracającą JSON.
 * @author Goral64
 */

namespace App\Controller\Panel;

use App\Entity\CompileRun;
use App\Monitoring\CompileQueue;
use App\Monitoring\DeviceAccessCheck;
use App\Monitoring\StatusStore;
use App\Repository\CompileRunRepository;
use App\Repository\DeviceRequestFailureRepository;
use App\Repository\GuiUpdateRepository;
use App\Settings\SettingsProvider;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function array_map;
use function in_array;

class MonitoringController extends AbstractController
{
    /** Ile wpisów historii pokazuje strona */
    private const HISTORY_LIMIT = 100;

    /** Ile ostatnich aktualizacji źródeł pokazuje strona */
    private const UPDATES_LIMIT = 20;

    /** Ile nieudanych zapytań urządzeń pokazuje strona */
    private const DEVICE_FAILURES_LIMIT = 50;

    public function __construct(
        private readonly CompileRunRepository $runs,
        private readonly GuiUpdateRepository $updates,
        private readonly DeviceRequestFailureRepository $deviceFailures,
        private readonly DeviceAccessCheck $deviceAccess,
        private readonly CompileQueue $queue,
        private readonly StatusStore $status,
        private readonly SettingsProvider $settings,
    ) {}

    #[Route('/monitoring', name: 'panel_monitoring', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $filter = $this->filter($request);

        return $this->render('panel/monitoring.html.twig', [
            'filter' => $filter,
            'history' => $this->runs->findRecent(self::HISTORY_LIMIT, $filter),
            'updates' => $this->updates->findRecent(self::UPDATES_LIMIT),
            'deviceFailures' => $this->deviceFailures->findRecent(self::DEVICE_FAILURES_LIMIT),
            'deviceAccess' => $this->deviceAccess->last(),
            'deviceHost' => $this->settings->get('monitoring.device_host'),
            'keepDays' => $this->settings->getInt('monitoring.keep_days'),
            'data' => $this->data(),
        ]);
    }

    /**
     * Dane odświeżane przez stronę — bez przeładowania i bez skryptów w atrybutach HTML.
     */
    #[Route('/monitoring/dane', name: 'panel_monitoring_data', methods: ['GET'])]
    public function refresh(): JsonResponse
    {
        return new JsonResponse($this->data());
    }

    /**
     * @return array<string, mixed>
     */
    private function data(): array
    {
        $status = $this->status->read();

        return [
            'queue' => array_map(
                static fn($item): array => $item->toArray(),
                $this->queue->items(),
            ),
            'queueCounts' => $this->queue->counts(),
            'running' => array_map(
                static fn(CompileRun $run): array => [
                    'hash' => $run->getHash(),
                    'board' => $run->getBoard(),
                    'guiVer' => $run->getGuiVer(),
                    'lang' => $run->getLang(),
                    'startedAt' => $run->getStartedAt()->getTimestamp(),
                ],
                $this->runs->findAllRunning(),
            ),
            'stats' => [
                'day' => $this->runs->statsSince(new DateTimeImmutable('-1 day')),
                'week' => $this->runs->statsSince(new DateTimeImmutable('-7 days')),
            ],
            'status' => $status,
            'serverTime' => (new DateTimeImmutable())->getTimestamp(),
        ];
    }

    private function filter(Request $request): string
    {
        $filter = (string) $request->query->get('wynik', '');

        return in_array($filter, [CompileRun::RESULT_OK, CompileRun::RESULT_ERROR, CompileRun::RESULT_RUNNING, CompileRun::RESULT_UNKNOWN, CompileRun::RESULT_INTERRUPTED], true)
            ? $filter
            : '';
    }
}
