<?php

/**
 * GUI-Generic Builder
 * CleanMonitoringCommand.php — usuwa stare wpisy historii monitoringu (kompilacje, aktualizacje, nieudane zapytania urządzeń)
 * @author Goral64
 */

namespace App\Command;

use App\Repository\CompileRunRepository;
use App\Repository\DeviceRequestFailureRepository;
use App\Repository\GuiUpdateRepository;
use App\Settings\SettingsProvider;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function is_scalar;
use function sprintf;

#[AsCommand(
    name: 'app:maintenance:clean-monitoring',
    description: 'Usuwa wpisy historii kompilacji, aktualizacji i nieudanych zapytań urządzeń starsze niż monitoring.keep_days',
)]
class CleanMonitoringCommand extends Command
{
    public function __construct(
        private readonly CompileRunRepository $runs,
        private readonly GuiUpdateRepository $updates,
        private readonly DeviceRequestFailureRepository $deviceFailures,
        private readonly SettingsProvider $settings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('keep-days', null, InputOption::VALUE_REQUIRED, 'Nadpisuje ustawienie monitoring.keep_days');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $option = $input->getOption('keep-days');
        $keepDays = is_scalar($option) ? (int) $option : $this->settings->getInt('monitoring.keep_days');
        if ($keepDays < 1) {
            $io->error('Okres przechowywania historii musi być dodatnią liczbą dni.');

            return Command::INVALID;
        }

        $limit = (new DateTimeImmutable())->modify("-{$keepDays} days");
        $removedRuns = $this->runs->deleteOlderThan($limit);
        $removedUpdates = $this->updates->deleteOlderThan($limit);
        $removedFailures = $this->deviceFailures->deleteOlderThan($limit);

        $io->success(sprintf(
            'Usunięto wpisów starszych niż %d dni — kompilacje: %d, aktualizacje GUI-Generic: %d, nieudane zapytania urządzeń: %d',
            $keepDays,
            $removedRuns,
            $removedUpdates,
            $removedFailures,
        ));

        return Command::SUCCESS;
    }
}
