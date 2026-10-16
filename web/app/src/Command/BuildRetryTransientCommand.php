<?php

/**
 * GUI-Generic Builder
 * BuildRetryTransientCommand.php — usuwa wersje zakończone błędem przejściowym, żeby dało się je skompilować ponownie
 *
 * Nowe takie błędy obsługuje app:build:set-status; komenda dotyczy wersji zapisanych wcześniej.
 *
 * @author Goral64
 */

namespace App\Command;

use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Service\TransientBuildErrors;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function array_map;
use function count;
use function sprintf;

#[AsCommand(
    name: 'app:build:retry-transient',
    description: 'Usuwa wersje zakończone błędem przejściowym (np. „opening dependency file”), aby skompilowały się ponownie',
)]
class BuildRetryTransientCommand extends Command
{
    public function __construct(
        private readonly FirmwareBuildVersionRepository $versions,
        private readonly FirmwareBuildRepository $builds,
        private readonly TransientBuildErrors $transient,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Tryb testowy — pokaż wersje bez usuwania');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        $found = [];
        foreach ($this->versions->findErrorsContaining(TransientBuildErrors::FRAGMENT) as $version) {
            if (TransientBuildErrors::isTransient($version->getErrorLog())) {
                $found[] = $version;
            }
        }
        if ($found === []) {
            $io->success('Brak wersji z błędem przejściowym.');

            return Command::SUCCESS;
        }
        $io->table(['Wersja', 'Zlecono'], array_map(
            static fn($v): array => [$v->getPath(), $v->getCreatedAt()->format('Y-m-d H:i')],
            $found,
        ));
        if ($dryRun) {
            $io->note(sprintf('Tryb testowy — do usunięcia: %d.', count($found)));

            return Command::SUCCESS;
        }
        foreach ($found as $version) {
            $build = $version->getBuild();
            $this->transient->discard($version);
            // Zamówienie wskazujące usuniętą wersję nie jest już „error” — skompiluje się przy następnej prośbie
            if ($build->getHashUrl() === $version->getPath() && $build->getStatus() === 'error') {
                $this->builds->save($build->setStatus('outdated'));
            }
        }
        $io->success(sprintf('Usunięto wersji: %d — skompilują się przy następnym zamówieniu lub zapytaniu urządzenia.', count($found)));

        return Command::SUCCESS;
    }
}
