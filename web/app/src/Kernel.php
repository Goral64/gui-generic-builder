<?php

namespace App;

use App\Legacy\LegacyBootstrap;
use App\Settings\Settings;
use App\Settings\SettingsProvider;
use App\Settings\StandaloneSettingsFactory;
use App\State\SourceVersionStore;
use App\State\StateStore;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * Wspólny punkt obu ścieżek startu: konsola (boot()) i żądanie HTTP (handle() → preBoot(), metoda prywatna).
     */
    protected function initializeContainer(): void
    {
        $this->bootLegacy();

        parent::initializeContainer();
    }

    public function boot(): void
    {
        $this->bootLegacy();

        parent::boot();

        // Dalej ustawienia z usługi kontenera (wspólny stan z panelem i komendami).
        // has(): zapisany kontener może pochodzić sprzed wdrożenia (środowisko prod nie przebudowuje go samo).
        $container = $this->getContainer();
        $settings = $container->has(SettingsProvider::class) ? $container->get(SettingsProvider::class) : null;
        if ($settings instanceof SettingsProvider) {
            Settings::setProvider($settings);
        }
        $state = $container->has(StateStore::class) ? $container->get(StateStore::class) : null;
        if ($state instanceof StateStore) {
            StateStore::setShared($state);
        }
        $versions = $container->has(SourceVersionStore::class) ? $container->get(SourceVersionStore::class) : null;
        if ($versions instanceof SourceVersionStore) {
            SourceVersionStore::setShared($versions);
        }
    }

    /**
     * Stałe globalne starego kodu muszą istnieć przed kompilacją kontenera —
     * Symfony w trybie debug odczytuje stałe i domyślne wartości właściwości klas usług.
     */
    private function bootLegacy(): void
    {
        LegacyBootstrap::run(StandaloneSettingsFactory::create());
    }
}
