<?php

/**
 * GUI-Generic Builder
 * ConverterFeedbackController.php — zgłoszenia problemów z konwerterem konfiguracji starego GUI-Generic
 * @author Goral64
 */

namespace App\Controller\Panel;

use App\Entity\ConverterFeedback;
use App\Panel\ActivityLogger;
use App\Repository\ConverterFeedbackRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

use function in_array;
use function json_encode;
use function sprintf;

use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

class ConverterFeedbackController extends AbstractController
{
    public function __construct(
        private readonly ConverterFeedbackRepository $feedback,
        private readonly ActivityLogger $activity,
    ) {}

    #[Route('/konwerter', name: 'panel_converter', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = (string) $request->query->get('stan', ConverterFeedback::STATUS_NEW);
        if (!in_array($status, ['', ConverterFeedback::STATUS_NEW, ConverterFeedback::STATUS_HANDLED], true)) {
            $status = ConverterFeedback::STATUS_NEW;
        }

        return $this->render('panel/converter_feedback.html.twig', [
            'entries' => $this->feedback->findLatest(200, $status),
            'status' => $status,
        ]);
    }

    #[Route('/konwerter/{id<\d+>}', name: 'panel_converter_show', methods: ['GET'])]
    public function show(int $id): Response
    {
        $entry = $this->find($id);

        return $this->render('panel/converter_feedback_show.html.twig', [
            'entry' => $entry,
            'result' => json_encode($entry->getResult(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
    }

    #[Route('/konwerter/{id<\d+>}/plik', name: 'panel_converter_file', methods: ['GET'])]
    public function download(int $id): Response
    {
        $entry = $this->find($id);
        $response = new Response($entry->getDatFile());
        $response->headers->set('Content-Type', 'application/octet-stream');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            sprintf('zgloszenie-%d.dat', $entry->getId()),
        ));

        return $response;
    }

    #[Route('/konwerter/{id<\d+>}/obsluzone', name: 'panel_converter_handled', methods: ['POST'])]
    public function handled(int $id, Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('panel_converter', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $entry = $this->find($id);
        $entry->markHandled();
        $this->feedback->save($entry);
        $this->activity->log('converter.handled', '#' . $entry->getId());
        $this->addFlash('success', sprintf('Zgłoszenie #%d oznaczone jako obsłużone.', $entry->getId()));

        return $this->redirectToRoute('panel_converter');
    }

    #[Route('/konwerter/{id<\d+>}/usun', name: 'panel_converter_delete', methods: ['POST'])]
    public function delete(int $id, Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('panel_converter', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $entry = $this->find($id);
        $this->feedback->remove($entry);
        $this->activity->log('converter.delete', '#' . $id);
        $this->addFlash('success', sprintf('Zgłoszenie #%d usunięte.', $id));

        return $this->redirectToRoute('panel_converter');
    }

    private function find(int $id): ConverterFeedback
    {
        return $this->feedback->find($id) ?? throw $this->createNotFoundException();
    }
}
