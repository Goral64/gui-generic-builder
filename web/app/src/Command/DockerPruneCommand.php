<?php

/**
 * GUI-Generic Builder
 * DockerPruneCommand.php — porządki Dockera: obrazy bez nazwy i cache budowania obrazów ponad limit
 * Działa na całym Dockerze hosta (gniazdo w kontenerze scheduler). Wolumenów i obrazów z nazwą nie rusza.
 * @author Goral64
 */

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;

use function is_scalar;
use function preg_match;
use function sprintf;
use function trim;

#[AsCommand(
    name: 'app:maintenance:docker-prune',
    description: 'Usuwa obrazy Dockera bez nazwy i najdawniej używany cache budowania obrazów ponad 10 GB',
)]
class DockerPruneCommand extends Command
{
    public const CACHE_GB = 10;
    private const TIMEOUT = 900;

    protected function configure(): void
    {
        $this->addOption('cache-gb', null, InputOption::VALUE_REQUIRED, 'Wielkość cache budowania, która zostaje (GB)', (string) self::CACHE_GB);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $option = $input->getOption('cache-gb');
        $cacheGb = is_scalar($option) ? (int) $option : self::CACHE_GB;
        if ($cacheGb < 1) {
            $io->error('Wielkość cache budowania musi być dodatnią liczbą GB.');

            return Command::INVALID;
        }

        // Obrazy bez nazwy (<none>) zostają po każdej przebudowie usługi. Cache budowania: filtr wieku (until) nie
        // usuwa starych wpisów, dlatego limit wielkości — Docker usuwa najdawniej używane, świeże zostają do kolejnej budowy
        $steps = [
            'Obrazy bez nazwy' => ['docker', 'image', 'prune', '--force'],
            'Cache budowania' => ['docker', 'builder', 'prune', '--force', '--all', '--keep-storage', $cacheGb . 'GB'],
        ];
        $failed = false;
        foreach ($steps as $label => $command) {
            $process = new Process($command, null, null, null, self::TIMEOUT);
            $process->run();
            if (!$process->isSuccessful()) {
                $io->error(sprintf('%s: %s', $label, trim($process->getErrorOutput() . ' ' . $process->getOutput())));
                $failed = true;
                continue;
            }
            $io->writeln(sprintf('%s: zwolniono %s', $label, self::reclaimed($process->getOutput()) ?? '0B'));
        }

        if ($failed) {
            return Command::FAILURE;
        }
        $io->success('Porządki Dockera zakończone');

        return Command::SUCCESS;
    }

    /**
     * Ilość zwolnionego miejsca z wyniku „docker … prune” („Total reclaimed space: 1.2GB”, BuildKit: „Total: 1.2GB”).
     */
    public static function reclaimed(string $output): ?string
    {
        return preg_match('/^Total(?: reclaimed space)?:\s*(\S+)/mi', $output, $match) === 1 ? $match[1] : null;
    }
}
