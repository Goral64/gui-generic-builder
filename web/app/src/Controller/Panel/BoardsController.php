<?php

/**
 * GUI-Generic Builder
 * BoardsController.php — płytki formularza, osobno dla każdego trybu (zakładki /, /test, /fork, /fork-test): które
 * z zadeklarowanych przez firmware trybu (sekcja BOARDS w builder.json) są dostępne, ich nazwy, kolejność, oznaczenie
 * beta, rozmiary pamięci oraz płytka i pamięć domyślna
 *
 * Ustawienia trafiają do app_state (builder.boards, per tryb) i działają od razu; katalog płytek z rdzeni (wspólny)
 * odświeża zadanie harmonogramu make_boards (app:arduino:boards).
 *
 * @author Goral64
 */

namespace App\Controller\Panel;

use App\Panel\ActivityLogger;
use App\Repository\ScheduleTaskStatusRepository;
use App\Sources\SourceBoards;
use App\Sources\SourceMode;
use App\Sources\SourcesSync;
use App\State\StateStore;
use arduino_cli\BoardCatalog;
use App\Firmware\Soc;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function explode;
use function in_array;
use function is_array;
use function is_numeric;
use function is_string;
use function mb_substr;
use function trim;
use function uasort;

class BoardsController extends AbstractController
{
    private const LABEL_MAX = 60;

    /** Tryby w adresie zakładki (SourceMode::value) */
    private const MODES = 'main|test|fork|fork-test';

    public function __construct(
        private readonly StateStore $state,
        private readonly SourceBoards $sourceBoards,
        private readonly ScheduleTaskStatusRepository $statuses,
        private readonly ActivityLogger $activity,
        private readonly SourcesSync $sources,
    ) {}

    #[Route('/plytki', name: 'panel_boards', methods: ['GET'])]
    public function start(): RedirectResponse
    {
        return $this->redirectToRoute('panel_boards_mode', ['tryb' => SourceMode::Main->value]);
    }

    #[Route('/plytki/{tryb}', name: 'panel_boards_mode', requirements: ['tryb' => self::MODES], methods: ['GET'])]
    public function index(string $tryb): Response
    {
        $mode = SourceMode::from($tryb);
        $tabs = [];
        foreach ($this->sources->modes() as $i => $info) {
            $tabs[SourceMode::cases()[$i]->value] = $info;
        }
        $parameters = [
            'mode' => $mode,
            'tabs' => $tabs,
            'catalogTask' => $this->statuses->get('make_boards'),
        ];
        $declaration = $this->sourceBoards->declarations()[$mode->value] ?? null;
        if ($declaration === null) {
            // Tryb bez ustawień albo bez sklonowanych źródeł — nie ma czego konfigurować
            return $this->render('panel/boards.html.twig', $parameters + ['declared' => false]);
        }
        [$catalog, $missing] = $this->catalog($mode);
        $rows = [];
        foreach ($this->state->get(StateStore::ARDUINO_BOARDS) ?? [] as $name => $board) {
            if (!is_array($board) || !is_string($board['id'] ?? null) || !in_array($board['id'], $declaration->boards, true)) {
                continue;
            }
            $fqbn = $board['id'];
            $rows[$fqbn] = [
                'fqbn' => $fqbn,
                'catalogName' => (string) $name,
                'soc' => Soc::label($catalog->soc($fqbn)),
                'settings' => $catalog->settings($fqbn),
                'flashSizes' => $catalog->allFlashSizes($fqbn),
                'bootloader' => $catalog->details($fqbn)['bootloader_addr'] ?? '—',
            ];
        }
        uasort($rows, static fn(array $a, array $b): int => [$a['settings']['order'], $a['settings']['label']] <=> [$b['settings']['order'], $b['settings']['label']]);
        $defaults = [];
        foreach ($catalog->formBoards() as $label => $board) {
            foreach ($catalog->flashSizes($board['id']) as $sizeLabel => $size) {
                $defaults[$board['id'] . '|' . $size] = $label . ' — ' . $sizeLabel;
            }
        }

        return $this->render('panel/boards.html.twig', $parameters + [
            'declared' => true,
            'fallbackList' => !$declaration->declared,
            'rows' => $rows,
            'missing' => $missing,
            'defaults' => $defaults,
            'defaultChoice' => $catalog->defaultBoard() . '|' . $catalog->defaultFlashSize(),
        ]);
    }

    #[Route('/plytki/{tryb}', name: 'panel_boards_save', requirements: ['tryb' => self::MODES], methods: ['POST'])]
    public function save(Request $request, string $tryb): RedirectResponse
    {
        $mode = SourceMode::from($tryb);
        if (!$this->isCsrfTokenValid('panel_boards', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Nieprawidłowy token formularza — spróbuj ponownie.');

            return $this->redirectToRoute('panel_boards_mode', ['tryb' => $tryb]);
        }
        $declaration = $this->sourceBoards->declarations()[$mode->value] ?? null;
        if ($declaration === null) {
            $this->addFlash('error', 'Tryb ' . $mode->urlPrefix() . '/ nie ma źródeł — nie ma czego zapisać.');

            return $this->redirectToRoute('panel_boards_mode', ['tryb' => $tryb]);
        }
        [$catalog] = $this->catalog($mode);
        $posted = $request->request->all('plytki');
        $boards = [];
        foreach ($this->state->get(StateStore::ARDUINO_BOARDS) ?? [] as $board) {
            if (!is_array($board) || !is_string($board['id'] ?? null)) {
                continue;
            }
            $fqbn = $board['id'];
            // Płytki spoza deklaracji trybu nie mają formatki — zostają ich dotychczasowe ustawienia
            if (!in_array($fqbn, $declaration->boards, true)) {
                $saved = $catalog->savedSettings($fqbn);
                if ($saved !== null) {
                    $boards[$fqbn] = $saved;
                }
                continue;
            }
            $data = is_array($posted[$fqbn] ?? null) ? $posted[$fqbn] : [];
            // Tylko rozmiary pamięci, które płytka ma w rdzeniu
            $available = $catalog->allFlashSizes($fqbn);
            $flash = [];
            foreach (is_array($data['flash'] ?? null) ? $data['flash'] : [] as $size) {
                if (is_string($size) && in_array($size, $available, true)) {
                    $flash[] = $size;
                }
            }
            // Płytka bez rozmiaru pamięci byłaby w formularzu bezużyteczna — zostają poprzednie rozmiary
            if ($flash === []) {
                $flash = $catalog->settings($fqbn)['flash'];
                $this->addFlash('info', "{$fqbn}: nie zaznaczono żadnego rozmiaru pamięci — zostały poprzednie.");
            }
            $label = is_string($data['label'] ?? null) ? trim(mb_substr($data['label'], 0, self::LABEL_MAX)) : '';
            $boards[$fqbn] = [
                'enabled' => isset($data['enabled']),
                'label' => $label !== '' ? $label : $catalog->settings($fqbn)['label'],
                'order' => is_numeric($data['order'] ?? null) ? (int) $data['order'] : $catalog->settings($fqbn)['order'],
                'beta' => isset($data['beta']),
                'flash' => $flash,
            ];
        }
        $default = explode('|', (string) $request->request->get('domyslna', ''), 2);
        $config = ['boards' => $boards, 'default' => ['fqbn' => $default[0], 'flash' => $default[1] ?? '']];
        $this->state->put(BoardCatalog::CONFIG, BoardCatalog::withModeConfig($this->state->get(BoardCatalog::CONFIG) ?? [], $mode, $config));
        BoardCatalog::setCurrent(null);
        $prefix = $mode->urlPrefix() . '/';
        $this->activity->log('panel.boards', $mode->value, "Zapisano ustawienia płytek trybu {$prefix}; domyślna: " . $default[0] . ' ' . ($default[1] ?? ''));
        $this->addFlash('success', "Zapisano ustawienia płytek trybu {$prefix} — formularz tego trybu korzysta z nich od razu.");

        return $this->redirectToRoute('panel_boards_mode', ['tryb' => $tryb]);
    }

    #[Route('/plytki/odswiez', name: 'panel_boards_refresh', methods: ['POST'])]
    public function refresh(Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('panel_boards', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Nieprawidłowy token formularza — spróbuj ponownie.');

            return $this->redirectToRoute('panel_boards');
        }
        $tryb = (string) $request->request->get('tryb', SourceMode::Main->value);
        $tryb = SourceMode::tryFrom($tryb) !== null ? $tryb : SourceMode::Main->value;
        $status = $this->statuses->get('make_boards');
        $status->request($this->activity->currentActor());
        $this->statuses->save($status);
        $this->activity->log('panel.schedule_run', 'make_boards');
        $this->addFlash('success', 'Zlecono odświeżenie katalogu płytek — scheduler wykona je w ciągu minuty.');

        return $this->redirectToRoute('panel_boards_mode', ['tryb' => $tryb]);
    }

    /**
     * Katalog płytek trybu (jego deklaracje i ustawienia) oraz zadeklarowane przez tryb płytki, których nie ma
     * w rdzeniach.
     *
     * @return array{0: BoardCatalog, 1: list<string>}
     */
    private function catalog(SourceMode $mode): array
    {
        $catalogData = $this->state->get(StateStore::ARDUINO_BOARDS) ?? [];
        $known = [];
        foreach ($catalogData as $board) {
            if (is_array($board) && is_string($board['id'] ?? null)) {
                $known[] = $board['id'];
            }
        }
        $declared = $this->sourceBoards->declarations()[$mode->value]->boards ?? [];
        $missing = [];
        foreach ($declared as $fqbn) {
            if (!in_array($fqbn, $known, true) && !in_array($fqbn, $missing, true)) {
                $missing[] = $fqbn;
            }
        }
        $config = BoardCatalog::modeConfig($this->state->get(BoardCatalog::CONFIG) ?? [], $mode);

        return [new BoardCatalog($catalogData, $declared, $config), $missing];
    }
}
