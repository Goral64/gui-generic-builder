<?php

/**
 * GUI-Generic Builder
 * PlatformioPackagesCommand.php — pakiety PlatformIO dla platformio.ini źródeł trybów (zadanie platformio_packages)
 * @author Goral64
 */

namespace App\Command;

use App\Platformio\PackageInstaller;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function sprintf;

#[AsCommand(
    name: 'app:platformio:packages',
    description: 'Instaluje pakiety PlatformIO (platformy, toolchainy) dla platformio.ini źródeł, gdy plik się zmienił',
)]
class PlatformioPackagesCommand extends Command
{
    public function __construct(
        private readonly PackageInstaller $installer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Instalacja także bez zmian w platformio.ini');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $results = $this->installer->install((bool) $input->getOption('force'));
        if ($results === []) {
            $io->text('platformio.ini źródeł bez zmian — nic do instalacji');

            return Command::SUCCESS;
        }
        $failed = 0;
        foreach ($results as $source => $result) {
            if ($result['status'] === 'ok') {
                $io->text(sprintf('%-14s pakiety zainstalowane', $source));
            } else {
                $failed++;
                $io->error(sprintf('%s: %s', $source, $result['message']));
            }
        }

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
