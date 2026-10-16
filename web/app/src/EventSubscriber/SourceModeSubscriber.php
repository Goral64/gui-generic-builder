<?php

/**
 * GUI-Generic Builder
 * SourceModeSubscriber.php — dostępność trybów pobocznych (/test, /fork, /fork-test) i zdjęcie ich prefiksu
 *
 * Punkt wejścia trybu (public/test.php, fork.php, fork-test.php) ustawia TEST/FORK i BASEURL, a Symfony dostaje
 * REQUEST_URI z prefiksem trybu. Subscriber zdejmuje prefiks przed routingiem, dzięki czemu te same trasy (/)
 * działają we wszystkich trybach.
 *
 * Tryb bez kompletnych ustawień (App\Sources\SourceMode::isConfigured) odpowiada 404 — synchronizacja źródeł usuwa
 * też jego kod z dysku. Tryb skonfigurowany, ale jeszcze bez sklonowanego repozytorium — 503 „przygotowanie źródeł”.
 * Tryb główny obsługują kontrolery (bez źródeł blokowany jest tylko formularz i nowe zamówienia).
 *
 * @author Goral64
 */

namespace App\EventSubscriber;

use App\Settings\SettingsProvider;
use App\Sources\SourceMode;
use App\Sources\SourceUnavailablePage;
use Config\Languages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

use function ltrim;
use function str_starts_with;
use function strlen;
use function strpos;
use function substr;

class SourceModeSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly SettingsProvider $settings,
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    public static function getSubscribedEvents(): array
    {
        // Priorytet 100 — przed RouterListener (32) i innymi listenerami
        return [
            KernelEvents::REQUEST => ['onRequest', 100],
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        $mode = SourceMode::current();
        if ($mode === SourceMode::Main || !$event->isMainRequest()) {
            return;
        }
        if (!$mode->isConfigured($this->settings)) {
            throw new NotFoundHttpException("Tryb {$mode->label()} jest wyłączony");
        }
        if (!$mode->isReady($this->dataDir, $this->settings)) {
            $event->setResponse(SourceUnavailablePage::response($mode->unavailableReason($this->dataDir, $this->settings), Languages::getCurrentLanguage()));

            return;
        }

        $prefix = $mode->urlPrefix();
        $request = $event->getRequest();
        $uri = $request->getRequestUri();

        // Wyodrębnij ścieżkę i query string z REQUEST_URI
        $queryPos = strpos($uri, '?');
        $path = $queryPos !== false ? substr($uri, 0, $queryPos) : $uri;
        $query = $queryPos !== false ? substr($uri, $queryPos) : '';

        // Po prefiksie koniec ścieżki lub / — nie /test.php, /testing, /fork-test (dla /fork) itp.
        if ($path !== $prefix && !str_starts_with($path, $prefix . '/')) {
            return;
        }

        // Zdjęcie prefiksu: /fork → /, /fork/foo → /foo
        $newPath = '/' . ltrim(substr($path, strlen($prefix)), '/');

        // Zainicjuj Request od nowa ze zmodyfikowanym REQUEST_URI
        // (wymusza przeliczenie pathInfo i baseUrl przez Symfony)
        $server = $request->server->all();
        $server['REQUEST_URI'] = $newPath . $query;

        $request->initialize(
            $request->query->all(),
            $request->request->all(),
            $request->attributes->all(),
            $request->cookies->all(),
            $request->files->all(),
            $server,
            $request->getContent(),
        );
    }
}
