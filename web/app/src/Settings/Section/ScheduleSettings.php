<?php

/**
 * GUI-Generic Builder
 * ScheduleSettings.php — harmonogram zadań (wyrażenia cron, strefa Europe/Warsaw)
 * @author Goral64
 */

namespace App\Settings\Section;

use App\Settings\SettingDefinition;
use App\Settings\SettingsSectionInterface;
use App\Settings\SettingType;

final class ScheduleSettings implements SettingsSectionInterface
{
    private const HELP = 'Wyrażenie cron (minuta godzina dzień miesiąc dzień_tygodnia). Puste = zadanie wyłączone.';

    public function getGroup(): string
    {
        return 'schedule';
    }

    public function getPosition(): int
    {
        return 60;
    }

    public function getLabel(): string
    {
        return 'Harmonogram';
    }

    public function getDefinitions(): array
    {
        $tasks = [
            'make_cores' => ['Lista rdzeni Arduino', '1 2 * * *'],
            'make_boards' => ['Lista płytek', '2 2 * * *'],
            'platformio_packages' => ['Pakiety PlatformIO po zmianie platformio.ini w źródłach', '*/10 * * * *'],
            'clear_sketch' => ['Czyszczenie katalogów szkiców', '48 * * * *'],
            'clean_bin' => ['Usuwanie firmware bez aktywnego symlinka', '56 * * * *'],
            'clear_errors' => ['Czyszczenie błędów kompilacji', '12 * * * *'],
            'notify_errors' => ['Powiadomienia o błędach kompilacji', '*/15 * * * *'],
            'delete_inactive_symlinks' => ['Usuwanie przerwanych symlinków', '5 2 * * *'],
            'delete_empty_metas' => ['Usuwanie pustych metadanych', '7 2 * * *'],
            'sources_sync' => ['Okresowa synchronizacja źródeł GUI-Generic', ''],
            'backup_database' => ['Kopia zapasowa bazy danych', '30 1 * * *'],
            'install_cores' => ['Instalacja wersji rdzeni Arduino (wybór na stronie Rdzenie Arduino)', ''],
            'clean_monitoring' => ['Czyszczenie historii monitoringu', '40 2 * * *'],
            'close_orphan_runs' => ['Zamykanie osieroconych wpisów historii kompilacji', '*/5 * * * *'],
            'check_device_access' => ['Sprawdzanie, czy urządzenia mogą pytać o aktualizacje (adres w ustawieniach monitoringu)', '*/15 * * * *'],
            'clean_converter_feedback' => ['Usuwanie zgłoszeń konwertera starszych niż 180 dni', '45 2 * * *'],
            'check_option_translations' => ['Sprawdzanie tłumaczeń opisów opcji (języki inne niż pl i en)', '20 3 * * *'],
            'docker_prune' => ['Porządki Dockera: obrazy bez nazwy, cache budowania obrazów ponad 10 GB (cały Docker serwera; stary builder robi to samo w środę — uzupełniają się)', '30 4 * * 0'],
            'builder_update' => ['Aktualizacja buildera z GitHuba (wykonuje deploy/auto-update.sh z crona na hoście)', ''],
        ];

        $definitions = [];
        foreach ($tasks as $name => [$label, $default]) {
            $definitions[] = new SettingDefinition("schedule.{$name}", $label, SettingType::Cron, $default, help: self::HELP);
        }

        return $definitions;
    }
}
