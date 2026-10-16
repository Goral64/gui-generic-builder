<?php
/**
 * GUI-Generic Builder
 * DeleteInactiveSymlinksCommand.php — usuwa przerwane symlinki z katalogu symlinks/
 * Odpowiednik skryptu deletingInactiveSymlinks.sh z integracją bazy danych.
 * @author Goral64
 */

namespace App\Command;

use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function basename;
use function glob;
use function is_dir;
use function is_link;
use function unlink;

#[AsCommand(
    name: 'app:maintenance:delete-inactive-symlinks',
    description: 'Usuwa przerwane symlinki z katalogu symlinks/ i czyści hash_url w bazie danych',
)]
class DeleteInactiveSymlinksCommand extends Command
{
    public function __construct(
        private readonly FirmwareBuildRepository $firmwareBuildRepository,
        private readonly FirmwareBuildVersionRepository $versionRepository,
        #[Autowire('%env(DATA_DIR)%')] private readonly string $dataDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Tryb testowy — bez usuwania plików i zmian w bazie');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        $io->title('Usuwanie przerywanych symlinków');
        if ($dryRun) {
            $io->note('Tryb testowy (dry-run) — brak zmian na dysku i w bazie');
        }

        $symlinksDir = $this->dataDir . '/symlinks';
        $symlinks = glob($symlinksDir . '/*') ?: [];

        $removed = 0;
        $dbCleared = 0;
        $errors = 0;

        foreach ($symlinks as $symlink) {
            if (!is_link($symlink)) {
                continue;
            }
            // is_dir() podąża za symlinkiem — false gdy target nie istnieje
            if (is_dir($symlink)) {
                continue;
            }

            $hash = basename($symlink);
            $io->text("Przerwany symlink: $hash");

            if (!$dryRun) {
                if (!unlink($symlink)) {
                    $io->warning("Nie udało się usunąć symlinka: $symlink");
                    $errors++;
                    continue;
                }
            }
            $removed++;

            // Wyczyść hash_url i status w firmware_builds
            $entity = $this->firmwareBuildRepository->findByHash($hash);
            if ($entity !== null && $entity->getHashUrl() !== '') {
                // Aktualizuj firmware_build_versions — wersja wskazywana przez symlink staje się outdated
                $version = $this->versionRepository->findByPath($entity->getHashUrl());
                if ($version !== null && !$dryRun) {
                    $version->setStatus('outdated');
                    $this->versionRepository->save($version);
                }
                if (!$dryRun) {
                    $entity->setHashUrl('')->setStatus('outdated');
                    $this->firmwareBuildRepository->save($entity);
                }
                $dbCleared++;
            }
        }

        $io->success("Usunięto symlinków: $removed | zaktualizowano w DB: $dbCleared | błędów: $errors");

        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
