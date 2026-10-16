<?php

/**
 * GUI-Generic Builder
 * BackupDatabaseCommand.php — kopia zapasowa bazy danych i plików konfiguracyjnych
 * @author Goral64
 */

namespace App\Command;

use App\Backup\DatabaseBackup;
use App\Settings\SettingsProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function count;
use function implode;
use function is_scalar;
use function number_format;
use function sprintf;

#[AsCommand(
    name: 'app:backup:database',
    description: 'Wykonuje kopię zapasową bazy danych (i plików .env) oraz usuwa kopie starsze niż backup.keep_days',
)]
class BackupDatabaseCommand extends Command
{
    /** Główny .env projektu (montowany tylko do odczytu) i .env aplikacji Symfony */
    private const ENV_FILES = ['/run/ggb/build.env', '/var/www/html/.env'];

    public function __construct(
        private readonly DatabaseBackup $backup,
        private readonly SettingsProvider $settings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('keep-days', null, InputOption::VALUE_REQUIRED, 'Nadpisuje ustawienie backup.keep_days')
            ->addOption('no-env', null, InputOption::VALUE_NONE, 'Pomija kopię plików .env');
    }

    private static function size(int $bytes): string
    {
        return $bytes >= 1048576
            ? number_format($bytes / 1048576, 1, ',', ' ') . ' MB'
            : number_format($bytes / 1024, 1, ',', ' ') . ' kB';
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $keepDaysOption = $input->getOption('keep-days');
        $keepDays = is_scalar($keepDaysOption)
            ? (int) $keepDaysOption
            : $this->settings->getInt('backup.keep_days');
        if ($keepDays < 1) {
            $io->error('Okres przechowywania kopii musi być dodatnią liczbą dni.');

            return Command::INVALID;
        }

        $includeEnv = !$input->getOption('no-env') && $this->settings->getBool('backup.include_env');

        try {
            $result = $this->backup->run($includeEnv, $keepDays, self::ENV_FILES);
        } catch (\RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('Kopia bazy: %s (%s)', $result->databaseFile, self::size($result->bytes)));
        if ($result->envFile !== null) {
            $io->writeln('Kopia plików .env: ' . $result->envFile);
        }
        if ($result->removed !== []) {
            $io->writeln(sprintf(
                'Usunięto starych kopii (starszych niż %d dni): %d — %s',
                $keepDays,
                count($result->removed),
                implode(', ', $result->removed),
            ));
        }

        return Command::SUCCESS;
    }
}
