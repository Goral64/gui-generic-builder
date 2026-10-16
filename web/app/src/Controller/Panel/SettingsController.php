<?php

/**
 * GUI-Generic Builder
 * SettingsController.php — edycja ustawień runtime
 * @author Goral64
 */

namespace App\Controller\Panel;

use App\Notification\AdminNotifier;
use App\Panel\ActivityLogger;
use App\Settings\InvalidSettingValueException;
use App\Settings\SecretCipher;
use App\Settings\SettingsProvider;
use App\Sources\SourcesSync;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\EventListener\StopWorkerOnRestartSignalListener;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function implode;
use function microtime;
use function is_string;

class SettingsController extends AbstractController
{
    public function __construct(
        private readonly SettingsProvider $settings,
        private readonly ActivityLogger $activity,
        private readonly AdminNotifier $notifier,
        private readonly SecretCipher $cipher,
        private readonly SourcesSync $sources,
        #[Autowire(service: 'cache.messenger.restart_workers_signal')]
        private readonly CacheItemPoolInterface $restartSignal,
    ) {}

    #[Route('/ustawienia', name: 'panel_settings', methods: ['GET'])]
    public function index(): Response
    {
        $catalog = $this->settings->catalog();
        $groups = [];
        foreach ($catalog->groups() as $group => $label) {
            $items = [];
            foreach ($catalog->inGroup($group) as $definition) {
                $value = $this->settings->get($definition->key);
                $items[] = [
                    'definition' => $definition,
                    'value' => $definition->secret ? '' : $value,
                    'isSet' => $value !== '',
                    'source' => $this->settings->source($definition->key),
                ];
            }
            $groups[$group] = ['label' => $label, 'items' => $items];
        }

        return $this->render('panel/settings.html.twig', [
            'groups' => $groups,
            'problems' => $this->settings->problems(),
            'secretsAvailable' => $this->cipher->isAvailable(),
            'databaseAvailable' => $this->settings->isDatabaseAvailable(),
        ]);
    }

    #[Route('/ustawienia/{group}', name: 'panel_settings_save', methods: ['POST'])]
    public function save(string $group, Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('panel_settings', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Nieprawidłowy token formularza — spróbuj ponownie.');

            return $this->redirectToRoute('panel_settings');
        }

        $changed = [];
        $errors = [];
        foreach ($this->settings->catalog()->inGroup($group) as $definition) {
            $field = $request->request->all('ustawienia')[$definition->key] ?? null;
            $clear = $request->request->all('wyczysc')[$definition->key] ?? null;

            try {
                if ($clear !== null) {
                    // Powrót do zmiennej środowiskowej lub wartości domyślnej
                    if ($this->settings->remove($definition->key)) {
                        $changed[] = $definition->key;
                        $this->activity->log('settings.remove', $definition->key);
                    }
                    continue;
                }
                if (!is_string($field)) {
                    continue;
                }
                // Puste pole sekretu oznacza „bez zmian”
                if ($definition->secret && $field === '') {
                    continue;
                }
                if ($this->settings->set($definition->key, $field)) {
                    $changed[] = $definition->key;
                    $this->activity->log(
                        'settings.set',
                        $definition->key,
                        $definition->secret ? 'Zmieniono wartość sekretu.' : 'Nowa wartość: ' . $this->settings->get($definition->key),
                    );
                }
            } catch (InvalidSettingValueException $e) {
                $errors[] = $e->getMessage();
            } catch (\RuntimeException $e) {
                $errors[] = $definition->label . ': ' . $e->getMessage();
            }
        }

        foreach ($errors as $error) {
            $this->addFlash('error', $error);
        }
        if ($changed !== []) {
            $this->addFlash('success', 'Zapisano: ' . implode(', ', $changed));
            // Zmiana repozytoriów, gałęzi lub tokenu — źródła trzeba zsynchronizować
            // Nowe czasy zadań — scheduler buduje harmonogram przy starcie, więc zatrzymanie = ponowne wczytanie
            if ($group === 'schedule') {
                $item = $this->restartSignal->getItem(StopWorkerOnRestartSignalListener::RESTART_REQUESTED_TIMESTAMP_KEY);
                $this->restartSignal->save($item->set(microtime(true)));
                $this->addFlash('info', 'Scheduler uruchomi się ponownie z nowymi czasami (do minuty).');
            }
            if ($group === 'github') {
                $this->sources->request($this->activity->currentActor());
                $this->addFlash('info', 'Zlecono synchronizację źródeł GUI-Generic — automation wykona ją w ciągu minuty.');
            }
            $this->notifier->notify(
                'Zmiana konfiguracji przez panel',
                'Administrator ' . $this->activity->currentActor() . ' zmienił ustawienia: ' . implode(', ', $changed) . '.',
            );
        } elseif ($errors === []) {
            $this->addFlash('info', 'Brak zmian.');
        }

        return $this->redirectToRoute('panel_settings');
    }
}
