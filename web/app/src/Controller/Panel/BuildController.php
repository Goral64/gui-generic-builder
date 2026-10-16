<?php

/**
 * GUI-Generic Builder
 * BuildController.php — szczegóły kompilacji w panelu: zamówienie, wersje z plikami i logiem błędu,
 * przebiegi kompilacji oraz wyszukiwanie po początku hasha
 * @author Goral64
 */

namespace App\Controller\Panel;

use App\Entity\FirmwareBuildVersion;
use App\Monitoring\BuildFiles;
use App\Monitoring\CompileQueue;
use App\Repository\CompileRunRepository;
use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Service\BuildDataReader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

use function array_map;
use function count;
use function strtolower;
use function strlen;
use function trim;

class BuildController extends AbstractController
{
    /** Krótszy fragment dawałby zbyt wiele trafień */
    private const MIN_PREFIX = 4;

    public function __construct(
        private readonly FirmwareBuildRepository $builds,
        private readonly FirmwareBuildVersionRepository $versions,
        private readonly CompileRunRepository $runs,
        private readonly BuildFiles $files,
        private readonly CompileQueue $queue,
        private readonly BuildDataReader $buildData,
    ) {}

    #[Route('/kompilacja/szukaj', name: 'panel_build_search', methods: ['GET'])]
    public function search(Request $request): Response
    {
        $prefix = strtolower(trim((string) $request->query->get('hash', '')));

        if (strlen($prefix) < self::MIN_PREFIX) {
            $this->addFlash('error', 'Podaj co najmniej ' . self::MIN_PREFIX . ' pierwsze znaki hasha.');

            return $this->redirectToRoute('panel_monitoring');
        }

        $found = $this->builds->findByHashPrefix($prefix);
        if ($found === []) {
            $this->addFlash('error', 'Nie ma kompilacji, której hash zaczyna się od „' . $prefix . '”.');

            return $this->redirectToRoute('panel_monitoring');
        }
        if (count($found) === 1) {
            return $this->redirectToRoute('panel_build', ['hash' => $found[0]->getHash()]);
        }

        return $this->render('panel/build_search.html.twig', ['prefix' => $prefix, 'builds' => $found]);
    }

    #[Route('/kompilacja/{hash}', name: 'panel_build', requirements: ['hash' => '[0-9a-f]{32}'], methods: ['GET'])]
    public function show(string $hash): Response
    {
        $build = $this->builds->findByHash($hash) ?? throw new NotFoundHttpException('Nie ma kompilacji ' . $hash);

        $versions = array_map(
            fn(FirmwareBuildVersion $version): array => [
                'entity' => $version,
                'files' => $this->files->list($version->getPath()),
                'queueState' => $this->queue->stateForPath($version->getPath()),
                // Dane kompilacji z bazy (zapisywane tuż po kompilacji); plik tylko dla wersji sprzed tej zmiany
                'errorLog' => $version->getErrorLog() ?? $this->buildData->forPath($version->getPath(), BuildDataReader::ERROR_LOG),
                'statusLog' => $version->getStatusLog() ?? $this->buildData->forPath($version->getPath(), BuildDataReader::STATUS_LOG),
                'buildScript' => $version->getBuildScript() ?? $this->buildData->forPath($version->getPath(), BuildDataReader::BUILD_SCRIPT),
            ],
            $this->versions->findAllForHash($hash),
        );

        return $this->render('panel/build.html.twig', [
            'build' => $build,
            'versions' => $versions,
            'runs' => $this->runs->findForHash($hash),
        ]);
    }

    /**
     * Pobranie pliku z katalogu wersji — bez zwiększania liczników pobrań (w odróżnieniu od strony głównej).
     */
    #[Route(
        '/kompilacja/{hash}/wersja/{id}/{name}',
        name: 'panel_build_file',
        requirements: ['hash' => '[0-9a-f]{32}', 'id' => '\d+', 'name' => '[^/]+'],
        methods: ['GET'],
    )]
    public function download(string $hash, int $id, string $name): Response
    {
        $version = $this->versions->find($id);
        if (!$version instanceof FirmwareBuildVersion || $version->getHash() !== $hash) {
            throw new NotFoundHttpException('Nie ma takiej wersji kompilacji');
        }
        $path = $this->files->path($version->getPath(), $name) ?? throw new NotFoundHttpException('Nie ma takiego pliku');

        $response = new BinaryFileResponse($path);
        // Typ zgadnięty z zawartości bywa mylący (plik .bin ESP rozpoznawany jako program Windows)
        $response->headers->set('Content-Type', 'application/octet-stream');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name);

        return $response;
    }
}
