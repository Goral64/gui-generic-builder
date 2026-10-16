<?php

/**
 * GUI-Generic Builder
 * ArduinoInstallCoresCommand.php — instaluje wersje rdzeni Arduino wybrane w panelu (zadanie harmonogramu install_cores)
 * Na czas instalacji wstrzymuje kolejkę kompilacji (limit 0) i czeka na koniec trwających kompilacji;
 * potem odświeża katalog rdzeni i płytek oraz kopiuje pliki partycji GUI-Generic do rdzenia ESP32.
 * @author Goral64
 */

namespace App\Command;

use App\Arduino\CoreInstaller;
use App\Scheduler\CompileLimit;
use App\Sources\SourcesSync;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

use function implode;
use function is_numeric;
use function sleep;
use function sprintf;
use function time;
use function trim;

#[AsCommand(
    name: 'app:arduino:install-cores',
    description: 'Instaluje wersje rdzeni Arduino (arduino-cli, ESP8266, ESP32) wybrane w panelu',
)]
class ArduinoInstallCoresCommand extends Command
{
    /** Odświeżenie katalogu po instalacji (arduino-cli pobiera szczegóły płytek) */
    private const CATALOG_TIMEOUT = 600;

    public function __construct(
        private readonly CoreInstaller $installer,
        private readonly CompileLimit $compileLimit,
        private readonly SourcesSync $sources,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('wait-idle', null, InputOption::VALUE_REQUIRED, 'Najdłuższe oczekiwanie na koniec trwających kompilacji [s]', '1800');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $pending = $this->installer->pending();
        if ($pending === []) {
            // Po ręcznej naprawie (albo udanej instalacji mimo błędu kroku obok) stan nie może zostać na „error”
            if (($this->installer->lastState()['status'] ?? '') === 'error') {
                $this->installer->recordState('ok', 'Zainstalowane wersje zgodne z wyborem', []);
            }
            $io->success('Zainstalowane wersje zgodne z wyborem — bez zmian');

            return Command::SUCCESS;
        }
        $desired = [];
        foreach ($pending as $component => $core) {
            $desired[$component] = $core['desired'];
            $io->text(sprintf('%s: %s → %s', $core['label'], $core['installed'] ?: '?', $core['desired']));
        }

        $this->installer->recordState('running', 'Instalacja: ' . $this->describe($pending), $desired);
        $this->compileLimit->write(0);
        $errors = [];
        try {
            $option = $input->getOption('wait-idle');
            $waitIdle = is_numeric($option) ? (int) $option : 1800;
            $deadline = time() + $waitIdle;
            while ($this->sources->compilationInProgress()) {
                if (time() >= $deadline) {
                    throw new \RuntimeException("Kompilacje trwają dłużej niż {$waitIdle} s — instalacja odłożona");
                }
                sleep(5);
            }
            foreach ($pending as $component => $core) {
                try {
                    $this->installer->install($component, $core['id'], $core['desired']);
                    $io->text("{$core['label']} {$core['desired']}: zainstalowano");
                } catch (\RuntimeException|\InvalidArgumentException $e) {
                    $errors[] = "{$core['label']} {$core['desired']}: {$e->getMessage()}";
                }
            }
            // Katalog rdzeni i płytek (wersje, ścieżki esptool) oraz partycje GUI-Generic w nowym rdzeniu ESP32.
            // Osobne procesy: szczegóły płytek nowszych rdzeni potrafią przekroczyć limit pamięci PHP razem z instalacją.
            $this->runCommand('app:arduino:cores', $io);
            $this->runCommand('app:arduino:boards', $io);
            $partitions = $this->sources->copyPartitions();
            if (!$partitions->ok) {
                $errors[] = 'partycje: ' . $partitions->message;
            }
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
        } finally {
            $this->compileLimit->write();
        }

        if ($errors !== []) {
            $this->installer->recordState('error', implode("\n", $errors), $desired);
            $io->error($errors);

            return Command::FAILURE;
        }
        $this->installer->recordState('ok', 'Zainstalowano: ' . $this->describe($pending), $desired);
        $io->success('Zainstalowano: ' . $this->describe($pending));

        return Command::SUCCESS;
    }

    /**
     * @param array<string, array{label: string, installed: string, desired: string}> $pending
     */
    private function describe(array $pending): string
    {
        $parts = [];
        foreach ($pending as $core) {
            $parts[] = sprintf('%s %s → %s', $core['label'], $core['installed'] ?: '?', $core['desired']);
        }

        return implode(', ', $parts);
    }

    private function runCommand(string $name, SymfonyStyle $io): void
    {
        $process = new Process(['php', 'bin/console', $name, '--no-interaction'], $this->projectDir, null, null, self::CATALOG_TIMEOUT);
        $process->run();
        $io->text("{$name}: " . trim($process->getOutput() . ' ' . $process->getErrorOutput()));
        if (!$process->isSuccessful()) {
            throw new \RuntimeException("{$name} zakończone błędem — katalog rdzeni może być nieaktualny");
        }
    }
}
