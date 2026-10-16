<?php

/**
 * GUI-Generic Builder
 * ConverterFeedbackExportCommand.php — zapis zgłoszeń konwertera (plik .dat + opis i wynik w JSON) do katalogu
 * Pliki są bez danych dostępowych — do analizy i dopisania obsługi nowych wersji GUI-Generic.
 * @author Goral64
 */

namespace App\Command;

use App\Entity\ConverterFeedback;
use App\Repository\ConverterFeedbackRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function count;
use function file_put_contents;
use function is_dir;
use function is_scalar;
use function json_encode;
use function mkdir;
use function rtrim;
use function sprintf;

use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

#[AsCommand(
    name: 'app:converter:feedback-export',
    description: 'Zapisuje zgłoszenia konwertera (plik .dat i opis) do katalogu',
)]
class ConverterFeedbackExportCommand extends Command
{
    public function __construct(
        private readonly ConverterFeedbackRepository $feedback,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dir', null, InputOption::VALUE_REQUIRED, 'Katalog docelowy', '/tmp/converter-feedback')
            ->addOption('id', null, InputOption::VALUE_REQUIRED, 'Tylko zgłoszenie o tym numerze')
            ->addOption('status', null, InputOption::VALUE_REQUIRED, 'Stan zgłoszeń: new, handled albo pusty (wszystkie)', ConverterFeedback::STATUS_NEW);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dirOption = $input->getOption('dir');
        $dir = rtrim(is_scalar($dirOption) ? (string) $dirOption : '', '/');
        if ($dir === '' || (!is_dir($dir) && !mkdir($dir, 0775, true))) {
            $io->error('Nie można utworzyć katalogu docelowego.');

            return Command::FAILURE;
        }

        $id = $input->getOption('id');
        $status = $input->getOption('status');
        if (is_scalar($id) && (int) $id > 0) {
            $entry = $this->feedback->find((int) $id);
            $entries = $entry === null ? [] : [$entry];
        } else {
            $entries = $this->feedback->findLatest(1000, is_scalar($status) ? (string) $status : '');
        }

        foreach ($entries as $entry) {
            $base = sprintf('%s/zgloszenie-%d', $dir, $entry->getId());
            file_put_contents($base . '.dat', $entry->getDatFile());
            file_put_contents($base . '.json', (string) json_encode([
                'id' => $entry->getId(),
                'createdAt' => $entry->getCreatedAt()->format('Y-m-d H:i:s'),
                'forumNick' => $entry->getForumNick(),
                'description' => $entry->getDescription(),
                'generation' => $entry->getGeneration(),
                'arch' => $entry->getArch(),
                'actionTrigger' => $entry->isActionTrigger(),
                'builderVersion' => $entry->getBuilderVersion(),
                'lang' => $entry->getLang(),
                'status' => $entry->getStatus(),
                'result' => $entry->getResult(),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        $io->success(sprintf('Zapisano zgłoszeń: %d (katalog %s)', count($entries), $dir));

        return Command::SUCCESS;
    }
}
