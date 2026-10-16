<?php

/**
 * GUI-Generic Builder
 * CleanConverterFeedbackCommand.php — usuwa stare zgłoszenia problemów z konwerterem konfiguracji
 * @author Goral64
 */

namespace App\Command;

use App\Repository\ConverterFeedbackRepository;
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
    name: 'app:maintenance:clean-converter-feedback',
    description: 'Usuwa zgłoszenia problemów z konwerterem konfiguracji starsze niż 180 dni',
)]
class CleanConverterFeedbackCommand extends Command
{
    public const KEEP_DAYS = 180;

    public function __construct(
        private readonly ConverterFeedbackRepository $feedback,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('keep-days', null, InputOption::VALUE_REQUIRED, 'Okres przechowywania w dniach', (string) self::KEEP_DAYS);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $option = $input->getOption('keep-days');
        $keepDays = is_scalar($option) ? (int) $option : self::KEEP_DAYS;
        if ($keepDays < 1) {
            $io->error('Okres przechowywania zgłoszeń musi być dodatnią liczbą dni.');

            return Command::INVALID;
        }

        $removed = $this->feedback->deleteOlderThan((new DateTimeImmutable())->modify("-{$keepDays} days"));
        $io->success(sprintf('Usunięto zgłoszeń konwertera starszych niż %d dni: %d', $keepDays, $removed));

        return Command::SUCCESS;
    }
}
