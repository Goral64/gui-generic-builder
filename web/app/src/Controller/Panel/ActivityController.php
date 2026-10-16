<?php

/**
 * GUI-Generic Builder
 * ActivityController.php — dziennik działań administratorów
 * @author Goral64
 */

namespace App\Controller\Panel;

use App\Repository\AdminActivityRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ActivityController extends AbstractController
{
    private const ACTIONS = [
        'settings' => 'Ustawienia',
        'panel' => 'Akcje panelu',
        'auth' => 'Logowania',
        'admin' => 'Konta',
        'converter' => 'Zgłoszenia konwertera',
    ];

    public function __construct(
        private readonly AdminActivityRepository $activityRepository,
    ) {}

    #[Route('/dziennik', name: 'panel_activity', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $actor = (string) $request->query->get('kto', '');
        $action = (string) $request->query->get('rodzaj', '');

        return $this->render('panel/activity.html.twig', [
            'entries' => $this->activityRepository->findLatest(200, $actor, $action),
            'actors' => $this->activityRepository->distinctActors(),
            'actions' => self::ACTIONS,
            'actor' => $actor,
            'action' => $action,
        ]);
    }
}
