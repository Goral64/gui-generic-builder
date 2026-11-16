<?php

/**
 * GUI-Generic Builder
 * BuildMarkInvalidCommand.php — oznacza zamówienia nie do skompilowania statusem „invalid”
 *
 * Dotyczy zamówień sprzed walidacji formularza:
 * - rozmiar pamięci z innego układu (ESP32 z opcją „eesz”, ESP8266 z „PartitionScheme”) albo taki, którego rdzeń
 *   dla płytki nie ma (np. ESP8285 z 4 MB) — błąd „invalid option”,
 * - opcja niedostępna na układzie płytki (pole „soc” w builder.json, np. LAN8720 bez kontrolera EMAC).
 * Kompilacja kończy się u nich zawsze błędem, więc nie mają wracać do kolejki.
 *
 * @author Goral64
 */

namespace App\Command;

use App\Firmware\OrderValidation;
use arduino_cli\BoardCatalog;
use arduino_cli\Build;
use App\Firmware\Options;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function array_chunk;
use function count;
use function implode;
use function is_array;
use function is_string;
use function json_decode;
use function sprintf;

#[AsCommand(
    name: 'app:build:mark-invalid',
    description: 'Oznacza statusem „invalid” zamówienia z rozmiarem pamięci albo opcją z innego układu',
)]
class BuildMarkInvalidCommand extends Command
{
    /** Statusy wersji, które nadal mogłyby zostać skompilowane */
    private const OPEN_STATUSES = ['wait', 'building', 'error'];

    public function __construct(
        private readonly Connection $connection,
        /** @var \Closure(): Options */
        #[AutowireServiceClosure(Options::class)]
        private readonly \Closure $options,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Tryb testowy — pokaż co by się zmieniło bez zapisu');
        $this->addOption('show', null, InputOption::VALUE_REQUIRED, 'Ile przykładowych zamówień wypisać', '10');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $show = (int) (is_string($input->getOption('show')) ? $input->getOption('show') : '10');

        $socRules = ($this->options)()->getSocRules();
        /** @var list<array{hash: string, board: string, flash_size: string, options: string, status: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT hash, board, flash_size, options, status FROM firmware_builds',
        );
        $hashes = [];
        $examples = [];
        foreach ($rows as $row) {
            $options = json_decode($row['options'], true);
            $unsupported = $socRules->unsupported(is_array($options) ? $options : [], BoardCatalog::current()->soc($row['board']));
            $reason = match (true) {
                OrderValidation::invalidFlashSize($row['board'], $row['flash_size'], BoardCatalog::current()) => 'pamięć ' . $row['flash_size'],
                $unsupported !== [] => 'opcje ' . implode(', ', $unsupported),
                default => null,
            };
            if ($reason === null) {
                continue;
            }
            if ($row['status'] !== Build::STATUS_INVALID) {
                $hashes[] = $row['hash'];
            }
            if (count($examples) < $show) {
                $examples[] = [$row['hash'], $row['board'], $reason, $row['status']];
            }
        }

        if ($examples !== []) {
            $io->table(['Hash', 'Płytka', 'Powód', 'Status'], $examples);
        }
        if ($hashes === []) {
            $io->success('Brak zamówień do oznaczenia.');

            return Command::SUCCESS;
        }
        $io->writeln(sprintf('Zamówień do oznaczenia: %d', count($hashes)));
        if ($dryRun) {
            $io->note('Tryb testowy — nic nie zapisano.');

            return Command::SUCCESS;
        }

        $builds = 0;
        $versions = 0;
        foreach (array_chunk($hashes, 500) as $chunk) {
            $builds += (int) $this->connection->executeStatement(
                'UPDATE firmware_builds SET status = ? WHERE hash IN (?)',
                [Build::STATUS_INVALID, $chunk],
                [1 => \Doctrine\DBAL\ArrayParameterType::STRING],
            );
            // Wersje, które jeszcze mogłyby trafić do kolejki; gotowe i nieaktualne zostają bez zmian
            $versions += (int) $this->connection->executeStatement(
                'UPDATE firmware_build_versions SET status = ? WHERE hash IN (?) AND status IN (?)',
                [Build::STATUS_INVALID, $chunk, self::OPEN_STATUSES],
                [
                    1 => \Doctrine\DBAL\ArrayParameterType::STRING,
                    2 => \Doctrine\DBAL\ArrayParameterType::STRING,
                ],
            );
        }
        $io->success(sprintf('Oznaczono zamówień: %d, wersji: %d.', $builds, $versions));

        return Command::SUCCESS;
    }
}
