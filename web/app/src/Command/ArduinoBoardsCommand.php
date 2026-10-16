<?php

/**
 * GUI-Generic Builder
 * ArduinoBoardsCommand.php — lista obsługiwanych płytek ze szczegółami (dawniej makeBoards.sh)
 * @author Goral64
 */

namespace App\Command;

use App\Arduino\ArduinoCli;
use App\Arduino\CatalogBuilder;
use App\Arduino\CatalogStorage;
use App\Sources\SourceBoards;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function count;
use function escapeshellarg;
use function explode;
use function is_string;
use function ksort;
use function preg_match;
use function str_starts_with;

#[AsCommand(
    name: 'app:arduino:boards',
    description: 'Zapisuje listę obsługiwanych płytek ze szczegółami w bazie (app_state)',
)]
class ArduinoBoardsCommand extends Command
{
    public function __construct(
        private readonly ArduinoCli $cli,
        private readonly CatalogBuilder $builder,
        private readonly CatalogStorage $storage,
        private readonly SourceBoards $sourceBoards,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $boards = [];
        // Płytki z builder.json trybów (sekcja BOARDS) i dotychczasowe — pozostałych kilkuset płytek rdzeni nie zapisujemy
        // Tylko szczegóły wybranych płytek — `board listall` to kilkanaście MB JSON (wszystkie płytki rdzeni)
        foreach ($this->sourceBoards->fqbns() as $fqbn) {
            try {
                $details = $this->builder->boardDetails($this->cli->json(['board', 'details', '-b', $fqbn]));
            } catch (\RuntimeException $e) {
                $io->warning("{$fqbn}: brak w zainstalowanych rdzeniach — pominięta ({$e->getMessage()})");
                continue;
            }
            if (str_starts_with($fqbn, 'esp32:')) {
                $details['partitions'] = $this->partitions($fqbn);
            }
            $name = is_string($details['name'] ?? null) ? $details['name'] : $fqbn;
            $boards[$name] = ['id' => $fqbn, 'details' => $details];
            $io->text("{$name} ({$fqbn})");
        }
        ksort($boards);
        if ($boards === []) {
            $io->error('arduino-cli nie zwrócił żadnej z obsługiwanych płytek — katalog płytek bez zmian');

            return Command::FAILURE;
        }
        $file = $this->storage->save(CatalogStorage::BOARDS, $boards);
        $io->success('Zapisano ' . count($boards) . " płytek w {$file}");

        return Command::SUCCESS;
    }

    /**
     * Tabele partycji schematów płytki (rozmiar pamięci, OTA, aplikacja) — z plików CSV zainstalowanego rdzenia.
     *
     * @return array<string, array{flash: int, ota: bool, app: int}>
     */
    private function partitions(string $fqbn): array
    {
        $id = explode(':', $fqbn)[2] ?? '';
        if (preg_match('/^[A-Za-z0-9_-]+$/', $id) !== 1) {
            return [];
        }
        $script = 'P=$(arduino-cli board details -b ' . escapeshellarg($fqbn) . ' --show-properties=expanded'
            . " | sed -n 's/^runtime.platform.path=//p'); [ -n \"\$P\" ] || exit 0; "
            . "sed -n 's/^" . $id . "\\.menu\\.PartitionScheme\\.\\([^.]*\\)\\.build\\.partitions=\\(.*\\)$/\\1 \\2/p' \"\$P/boards.txt\""
            . ' | while read -r s c; do [ -f "$P/tools/partitions/$c.csv" ] && { echo "== $s"; cat "$P/tools/partitions/$c.csv"; }; done; true';
        try {
            return $this->builder->partitions($this->cli->shell($script));
        } catch (\RuntimeException) {
            return [];
        }
    }
}
