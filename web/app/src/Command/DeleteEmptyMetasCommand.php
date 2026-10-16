<?php
/**
 * GUI-Generic Builder
 * DeleteEmptyMetasCommand.php — usuwa puste (0-bajtowe) pliki z katalogu metas/
 * Odpowiednik skryptu deletingEmptyMetas.sh.
 * @author Goral64
 */

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function filesize;
use function glob;
use function is_file;
use function unlink;

#[AsCommand(
    name: 'app:maintenance:delete-empty-metas',
    description: 'Usuwa puste (0-bajtowe) pliki meta z katalogu metas/',
)]
class DeleteEmptyMetasCommand extends Command
{
    public function __construct(
        #[Autowire('%env(DATA_DIR)%')] private readonly string $dataDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Tryb testowy — bez usuwania plików');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        $io->title('Usuwanie pustych plików meta');
        if ($dryRun) {
            $io->note('Tryb testowy (dry-run) — brak zmian na dysku');
        }

        $metaDir = $this->dataDir . '/metas';
        $files = glob($metaDir . '/*') ?: [];

        $removed = 0;
        $errors = 0;

        foreach ($files as $file) {
            if (!is_file($file) || filesize($file) !== 0) {
                continue;
            }
            $io->text('Pusty plik meta: ' . basename($file));
            if (!$dryRun && !unlink($file)) {
                $io->warning("Nie udało się usunąć: $file");
                $errors++;
                continue;
            }
            $removed++;
        }

        $io->success("Usunięto pustych plików: $removed | błędów: $errors");

        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
