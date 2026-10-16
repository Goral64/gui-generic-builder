<?php

/**
 * GUI-Generic Builder
 * SettingsGetCommand.php — wartość jednego ustawienia (dla skryptów bash)
 * @author Goral64
 */

namespace App\Command;

use App\Panel\ActivityLogger;
use App\Settings\SettingsProvider;
use App\Settings\UnknownSettingException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:settings:get',
    description: 'Wypisuje wartość ustawienia runtime (bez znaku nowej linii)',
)]
class SettingsGetCommand extends Command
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
            ->addArgument('key', InputArgument::REQUIRED, 'Klucz ustawienia (np. compile.max_parallel)')
            ->addOption('reveal', null, InputOption::VALUE_NONE, 'Wypisz także wartość sekretu');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = (new SymfonyStyle($input, $output))->getErrorStyle();
        /** @var string $key */
        $key = $input->getArgument('key');
        try {
            $definition = $this->settings->catalog()->get($key);
        } catch (UnknownSettingException $e) {
            $errors->writeln($e->getMessage());

            return Command::INVALID;
        }
        if ($definition->secret && !$input->getOption('reveal')) {
            $errors->writeln("{$key} jest sekretem — użyj --reveal");

            return Command::FAILURE;
        }
        if ($definition->secret) {
            $this->activity->log('settings.reveal', $key, 'Podgląd sekretu z konsoli.');
        }
        $output->write($this->settings->get($key), false, OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
