<?php

/**
 * GUI-Generic Builder
 * SettingsImportEnvCommand.php — jednorazowe przeniesienie wartości ze zmiennych środowiskowych do bazy
 * @author Goral64
 */

namespace App\Command;

use App\Notification\AdminNotifier;
use App\Panel\ActivityLogger;
use App\Settings\InvalidSettingValueException;
use App\Settings\SecretCipher;
use App\Settings\SettingSource;
use App\Settings\SettingsProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function count;
use function implode;

#[AsCommand(
    name: 'app:settings:import-env',
    description: 'Kopiuje do bazy wartości ustawień, które obecnie pochodzą ze zmiennych środowiskowych',
)]
class SettingsImportEnvCommand extends Command
{
    public function __construct(
        private readonly SettingsProvider $settings,
        private readonly AdminNotifier $notifier,
        private readonly SecretCipher $cipher,
        private readonly ActivityLogger $activity,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Tryb testowy — tylko lista zmian');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        if (!$this->settings->isDatabaseAvailable()) {
            $io->error('Baza ustawień niedostępna — uruchom najpierw migracje (doctrine:migrations:migrate)');

            return Command::FAILURE;
        }

        $rows = [];
        $imported = [];
        $failed = 0;
        foreach ($this->settings->catalog()->all() as $key => $definition) {
            if ($this->settings->source($key) !== SettingSource::Environment) {
                continue;
            }
            $shown = $definition->secret ? '••• (sekret)' : $this->settings->get($key);
            $status = $dryRun ? 'do importu' : 'zaimportowano';
            try {
                $this->settings->validate($key, $this->settings->envValue($definition));
                if ($definition->secret && !$this->cipher->isAvailable()) {
                    throw new \RuntimeException('brak klucza SETTINGS_ENCRYPTION_KEY');
                }
                if (!$dryRun) {
                    $this->settings->set($key, $this->settings->envValue($definition));
                    $imported[] = $key;
                }
            } catch (InvalidSettingValueException|\RuntimeException $e) {
                $status = 'BŁĄD: ' . $e->getMessage();
                ++$failed;
            }
            $rows[] = [$key, $definition->envVar, $shown, $status];
        }

        if ($rows === []) {
            $io->success('Brak wartości do importu — żadne ustawienie nie pochodzi ze zmiennych środowiskowych');

            return Command::SUCCESS;
        }
        $io->table(['Klucz', 'Zmienna', 'Wartość', 'Status'], $rows);

        if ($imported !== []) {
            $this->activity->log('settings.import', null, 'Zaimportowane ustawienia: ' . implode(', ', $imported) . '.');
            $this->notifier->notify(
                'Import konfiguracji ze zmiennych środowiskowych',
                'Zaimportowano do bazy ustawienia: ' . implode(', ', $imported) . '.',
            );
        }
        if ($failed > 0) {
            $io->error("Nie zaimportowano {$failed} ustawień");

            return Command::FAILURE;
        }
        $dryRun
            ? $io->note(count($rows) . ' ustawień do importu (tryb testowy)')
            : $io->success(count($imported) . ' ustawień zaimportowano');

        return Command::SUCCESS;
    }
}
