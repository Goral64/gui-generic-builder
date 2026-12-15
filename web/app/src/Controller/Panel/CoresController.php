<?php

/**
 * GUI-Generic Builder
 * CoresController.php — wersje rdzeni Arduino (arduino-cli, ESP8266, ESP32): zainstalowana, najnowsza, wybór
 * Wybór trafia do ustawień arduino.*_version, instaluje go scheduler (zadanie install_cores).
 * @author Goral64
 */

namespace App\Controller\Panel;

use App\Arduino\CoreInstaller;
use App\Arduino\PlatformioSources;
use App\Platformio\PackageInstaller;
use App\Platformio\SdkVariants;
use App\Platformio\PioEnvironments;
use App\Platformio\PlatformioReleases;
use App\Panel\ActivityLogger;
use App\Repository\ScheduleTaskStatusRepository;
use App\Settings\SettingsProvider;
use App\Sources\SourceMode;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function array_keys;
use function array_map;
use function array_values;
use function explode;
use function implode;
use function in_array;
use function is_string;
use function preg_replace;

class CoresController extends AbstractController
{
    public function __construct(
        private readonly CoreInstaller $installer,
        private readonly PlatformioSources $platformio,
        private readonly SettingsProvider $settings,
        private readonly ScheduleTaskStatusRepository $statuses,
        private readonly ActivityLogger $activity,
        private readonly PackageInstaller $packages,
        private readonly PlatformioReleases $platformioReleases,
        private readonly SdkVariants $sdk,
    ) {}

    #[Route('/rdzenie', name: 'panel_cores', methods: ['GET'])]
    public function index(): Response
    {
        $sources = $this->platformio->all();

        return $this->render('panel/cores.html.twig', [
            'cores' => $this->installer->overview(),
            'sources' => $sources,
            'platformio' => $this->platformioModes(),
            'packages' => $this->packages->known(),
            'platformioComponents' => $this->platformioComponents($sources),
            'sdk' => $this->sdk->status(),
            // Wersja rdzenia ESP32 z platformio.ini głównego repozytorium — tej używa GUI-Generic w PlatformIO
            'repoCore' => ['esp32' => $sources['gg']['esp32core'] ?? '', 'esp8266' => $sources['gg']['esp8266core'] ?? ''],
            'pending' => $this->installer->pending(),
            'last' => $this->installer->lastState(),
            'installTask' => $this->statuses->get('install_cores'),
            'catalogTask' => $this->statuses->get('make_cores'),
        ]);
    }

    /**
     * Składniki PlatformIO do tabeli informacyjnej: zainstalowane (stan z instalacji pakietów), deklaracje
     * z platformio.ini źródeł i najnowsze wydania (zadanie make_cores).
     *
     * @param array<string, array{label: string, esp8266: string, esp8266core: string, esp32: string, esp32core: string}> $sources
     * @return list<array{label: string, id: string, installed: string, repo: string, latest: string, newer: bool}>
     */
    private function platformioComponents(array $sources): array
    {
        // PlatformIO zapisuje wersję bez zer wiodących (55.3.312), wydanie pioarduino ma je w nazwie (55.03.312)
        $normalize = static fn(string $version): string => (string) preg_replace('/(?<=^|\.)0+(?=\d)/', '', $version);
        $newer = static fn(string $installed, string $latest): bool => $latest !== '' && $installed !== ''
            && !in_array($normalize($latest), array_map($normalize, explode(', ', $installed)), true);
        $platforms = $this->packages->platforms();
        $latest = $this->platformioReleases->latest();
        $declared = static function (string $key) use ($sources): string {
            $values = [];
            foreach ($sources as $source) {
                $value = $key === 'esp32' ? PlatformioSources::pioarduinoRelease($source['esp32']) : $source[$key];
                if ($value !== '') {
                    $values[$value] = true;
                }
            }

            return implode(', ', array_keys($values));
        };

        $components = [
            ['label' => 'PlatformIO Core', 'id' => 'platformio', 'installed' => $this->packages->coreVersion(), 'repo' => '', 'latest' => $latest['core']],
            ['label' => 'ESP8266', 'id' => 'espressif8266', 'installed' => implode(', ', $platforms['espressif8266'] ?? []), 'repo' => $declared('esp8266'), 'latest' => ''],
            ['label' => 'ESP32 (pioarduino)', 'id' => 'espressif32', 'installed' => implode(', ', $platforms['espressif32'] ?? []), 'repo' => $declared('esp32'), 'latest' => $latest['esp32']],
        ];

        return array_values(array_map(static fn(array $component): array => $component + ['newer' => $newer($component['installed'], $component['latest'])], $components));
    }

    #[Route('/rdzenie', name: 'panel_cores_save', methods: ['POST'])]
    public function save(Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('panel_cores', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Nieprawidłowy token formularza — spróbuj ponownie.');

            return $this->redirectToRoute('panel_cores');
        }

        $chosen = $request->request->all('wersja');
        $changed = [];
        foreach ($this->installer->overview() as $component => $core) {
            $version = $chosen[$component] ?? null;
            // Tylko wersje z listy do wyboru — lista pochodzi z katalogu rdzeni, nie z formularza
            if (!is_string($version) || !in_array($version, $core['available'], true)) {
                continue;
            }
            $key = CoreInstaller::COMPONENTS[$component]['setting'];
            if ($this->settings->set($key, $version)) {
                $changed[] = "{$core['label']} {$version}";
                $this->activity->log('settings.set', $key, 'Nowa wartość: ' . $version);
            }
        }

        if ($this->installer->pending() !== []) {
            $status = $this->statuses->get('install_cores');
            $status->request($this->activity->currentActor());
            $this->statuses->save($status);
            $this->addFlash('success', ($changed !== [] ? 'Wybrano: ' . implode(', ', $changed) . '. ' : '')
                . 'Zlecono instalację — scheduler wstrzyma kolejkę kompilacji, poczeka na trwające i zainstaluje (kilka minut).');
        } elseif ($changed !== []) {
            $this->addFlash('success', 'Zapisano: ' . implode(', ', $changed) . ' — te wersje są już zainstalowane.');
        } else {
            $this->addFlash('info', 'Bez zmian.');
        }

        return $this->redirectToRoute('panel_cores');
    }

    #[Route('/rdzenie/odswiez', name: 'panel_cores_refresh', methods: ['POST'])]
    public function refresh(Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('panel_cores', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Nieprawidłowy token formularza — spróbuj ponownie.');

            return $this->redirectToRoute('panel_cores');
        }
        $status = $this->statuses->get('make_cores');
        $status->request($this->activity->currentActor());
        $this->statuses->save($status);
        $this->activity->log('panel.schedule_run', 'make_cores');
        $this->addFlash('success', 'Zlecono odświeżenie listy wersji — scheduler wykona je w ciągu minuty.');

        return $this->redirectToRoute('panel_cores');
    }

    /**
     * Katalogi źródeł trybów kompilowanych przez PlatformIO (ustawienie compile.platformio_<tryb>).
     *
     * @return array<string, bool> katalog źródeł => kompilacja przez PlatformIO
     */
    private function platformioModes(): array
    {
        $modes = [];
        foreach (SourceMode::cases() as $mode) {
            $modes[$mode->directory()] = $this->settings->getBool(PioEnvironments::settingKey($mode));
        }

        return $modes;
    }
}
