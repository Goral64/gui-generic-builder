<?php

/**
 * GUI-Generic Builder
 * LogoutController.php — wylogowanie z panelu
 *
 * HTTP Basic nie ma mechanizmu wylogowania: przeglądarka pamięta dane logowania do zamknięcia okna.
 * Odpowiedź 401 z inną nazwą obszaru (realm) sprawia, że większość przeglądarek zapomina zapamiętane dane.
 *
 * @author Goral64
 */

namespace App\Controller\Panel;

use App\Panel\ActivityLogger;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function bin2hex;
use function random_bytes;

class LogoutController extends AbstractController
{
    public function __construct(
        private readonly ActivityLogger $activity,
    ) {}

    #[Route('/wyloguj', name: 'panel_logout', methods: ['GET'])]
    public function logout(): Response
    {
        $this->activity->log('auth.logout');

        $response = $this->render('panel/logout.html.twig');
        $response->setStatusCode(Response::HTTP_UNAUTHORIZED);
        // Zmieniona nazwa obszaru — przeglądarka przestaje wysyłać zapamiętane dane logowania
        $response->headers->set('WWW-Authenticate', 'Basic realm="Wylogowano ' . bin2hex(random_bytes(4)) . '"');

        return $response;
    }
}
