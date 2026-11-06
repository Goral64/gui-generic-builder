<?php

/**
 * GUI-Generic Builder
 * DiagnosticsController.php — procesy w kontenerach kompilacji (zbiera scheduler co minutę)
 * @author Goral64
 */

namespace App\Controller\Panel;

use App\Monitoring\CompilerDiagnostics;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function array_reverse;
use function array_slice;
use function is_array;

class DiagnosticsController extends AbstractController
{
    /** Ile zmian liczników z historii pokazuje strona */
    private const CHANGES_LIMIT = 200;

    public function __construct(
        private readonly CompilerDiagnostics $diagnostics,
    ) {}

    #[Route('/diagnostyka', name: 'panel_diagnostics', methods: ['GET'])]
    public function index(): Response
    {
        $data = $this->diagnostics->read();
        $history = is_array($data['history'] ?? null) ? $data['history'] : [];

        return $this->render('panel/diagnostics.html.twig', [
            'updatedAt' => $data['updatedAt'] ?? null,
            'containers' => is_array($data['containers'] ?? null) ? $data['containers'] : [],
            'services' => CompilerDiagnostics::SERVICES,
            'changes' => array_slice(array_reverse(self::changes($history)), 0, self::CHANGES_LIMIT),
        ]);
    }

    /**
     * Pełne dane (lista procesów, cgroup, historia z doby) — do analizy poza panelem.
     */
    #[Route('/diagnostyka/dane', name: 'panel_diagnostics_data', methods: ['GET'])]
    public function data(): JsonResponse
    {
        return new JsonResponse($this->diagnostics->read());
    }

    /**
     * Z próbek co minutę tylko te, w których zmienił się któryś licznik — od razu widać, co zostało po kompilacji.
     *
     * @param array<mixed> $history
     *
     * @return list<array<mixed>>
     */
    private static function changes(array $history): array
    {
        $changes = [];
        $last = null;
        foreach ($history as $sample) {
            if (!is_array($sample)) {
                continue;
            }
            $values = $sample;
            unset($values['t']);
            if ($values !== $last) {
                $changes[] = $sample;
                $last = $values;
            }
        }

        return $changes;
    }
}
