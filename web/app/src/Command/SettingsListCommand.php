<?php

/**
 * GUI-Generic Builder
 * SettingsListCommand.php — lista ustawień runtime z wartościami i źródłem
 * @author Goral64
 */

namespace App\Command;

use App\Panel\ActivityLogger;
use App\Settings\SettingsProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function array_keys;
use function array_map;

#[AsCommand(
    name: 'app:settings:list',
    description: 'Wyświetla ustawienia runtime (sekrety ukryte) i źródło ich wartości',
)]
class SettingsListCommand extends Command
{
    public function __construct(
        private readonly SettingsProvider $settings,
        private readonly ActivityLogger $activity,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('group', InputArgument::OPTIONAL, 'Tylko wybrana grupa (np. github)')
            ->addOption('reveal', null, InputOption::VALUE_NONE, 'Pokaż także wartości sekretów (odczyt zapisywany w dzienniku)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $catalog = $this->settings->catalog();
        $reveal = (bool) $input->getOption('reveal');
        /** @var string|null $group */
        $group = $input->getArgument('group');
        if ($reveal) {
            $this->activity->log('settings.reveal', $group ?? 'wszystkie', 'Podgląd sekretów z konsoli.');
        }
        if (!$this->settings->isDatabaseAvailable()) {
            $io->warning('Baza ustawień niedostępna — wartości ze zmiennych środowiskowych i domyślne');
        }

        foreach ($catalog->groups() as $groupName => $label) {
            if ($group !== null && $group !== $groupName) {
                continue;
            }
            $rows = [];
            foreach ($catalog->inGroup($groupName) as $definition) {
                $value = $this->settings->get($definition->key);
                if ($definition->secret && !$reveal) {
                    $value = $value === '' ? '' : '••• (ustawione)';
                }
                $rows[] = [$definition->key, $value, $this->settings->source($definition->key)->label()];
            }
            $io->section($label);
            $io->table(['Klucz', 'Wartość', 'Źródło'], $rows);
        }

        $problems = $this->settings->problems();
        if ($problems !== []) {
            $io->error('Problemy konfiguracji:');
            $io->listing(array_map(static fn(string $key, string $problem): string => "{$key}: {$problem}", array_keys($problems), $problems));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
