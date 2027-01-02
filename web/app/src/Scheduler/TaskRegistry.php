<?php

/**
 * GUI-Generic Builder
 * TaskRegistry.php — zadania harmonogramu i odpowiadające im komendy konsoli
 * Klucz zadania = nazwa ustawienia schedule.<klucz> z wyrażeniem cron.
 * @author Goral64
 */

namespace App\Scheduler;

use function array_key_exists;
use function array_keys;

final class TaskRegistry
{
    /** @var array<string, list<string>> */
    private const TASKS = [
        'make_cores' => ['app:arduino:cores'],
        'make_boards' => ['app:arduino:boards'],
        // Pakiety PlatformIO po zmianie platformio.ini w źródłach (bez zmian — nic nie robi)
        'platformio_packages' => ['app:platformio:packages'],
        'clear_sketch' => ['app:arduino:clear-sketches'],
        'clean_bin' => ['app:maintenance:clean-bin'],
        'clear_errors' => ['app:maintenance:clear-errors'],
        'notify_errors' => ['app:build:notify-errors'],
        'delete_inactive_symlinks' => ['app:maintenance:delete-inactive-symlinks'],
        'delete_empty_metas' => ['app:maintenance:delete-empty-metas'],
        // Czeka do 10 min na koniec kompilacji — synchronizacja podmienia pliki, z których korzystają
        'sources_sync' => ['app:sources:sync', '--wait-idle=600'],
        'backup_database' => ['app:backup:database'],
        // Wersje rdzeni wybrane w panelu; uruchamiane samo, gdy wybór różni się od zainstalowanych
        'install_cores' => ['app:arduino:install-cores'],
        'clean_monitoring' => ['app:maintenance:clean-monitoring'],
        // Wpisy historii „w toku” bez zadania w kolejce (padł skrypt kolejki, kompilacja się dokończyła)
        'close_orphan_runs' => ['app:build:interrupted', '--orphans'],
        // Publiczny adres po http i https, tak jak pytają urządzenia; e-mail tylko przy zmianie i raz na dobę
        'check_device_access' => ['app:monitoring:device-access'],
        // Zgłoszenia problemów z konwerterem konfiguracji starsze niż 180 dni
        'clean_converter_feedback' => ['app:maintenance:clean-converter-feedback'],
        // Braki tłumaczeń opisów opcji trybu głównego — e-mail do administratora tylko przy zmianie
        'check_option_translations' => ['app:translations:options', '--notify'],
        // Obrazy bez nazwy i cache budowania ponad 10 GB — cały Docker hosta; stary builder ma to samo zadanie w inny dzień
        'docker_prune' => ['app:maintenance:docker-prune'],
        // Tylko zlecenie — wdrożenie wykonuje deploy/auto-update.sh na hoście, wynik odbiera SchedulerTickHandler
        'builder_update' => ['app:builder:update-request'],
    ];

    /**
     * @return list<string>
     */
    public function tasks(): array
    {
        return array_keys(self::TASKS);
    }

    public function has(string $task): bool
    {
        return array_key_exists($task, self::TASKS);
    }

    /**
     * @return list<string>
     */
    public function command(string $task): array
    {
        return self::TASKS[$task] ?? throw new \InvalidArgumentException("Nieznane zadanie harmonogramu: {$task}");
    }

    public function settingKey(string $task): string
    {
        return 'schedule.' . $task;
    }
}
