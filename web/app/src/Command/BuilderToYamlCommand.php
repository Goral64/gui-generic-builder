<?php

/**
 * GUI-Generic Builder
 * BuilderToYamlCommand.php — konwersja builder.json do builder.yaml (przejście SuplaDeviceGUI na YAML)
 * @author Goral64
 */

namespace App\Command;

use App\Sources\BuilderFile;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function file_get_contents;
use function file_put_contents;
use function is_string;

#[AsCommand(
    name: 'app:builder:to-yaml',
    description: 'Zamienia builder.json na builder.yaml (ta sama zawartość, bez sekcji „Opis struktury”)',
)]
class BuilderToYamlCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('plik', InputArgument::REQUIRED, 'Ścieżka do builder.json')
            ->addOption('wynik', null, InputOption::VALUE_REQUIRED, 'Zapisz do pliku zamiast wypisywać');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $path = $input->getArgument('plik');
        $path = is_string($path) ? $path : '';
        $config = BuilderFile::parse((string) @file_get_contents($path), $path);
        if ($config === null) {
            $io->error("Nie da się wczytać {$path} (brak pliku albo błąd składni JSON).");

            return Command::FAILURE;
        }
        $yaml = BuilderFile::toYaml($config);
        $target = $input->getOption('wynik');
        if (!is_string($target) || $target === '') {
            $output->write($yaml, false, OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }
        file_put_contents($target, $yaml);
        // Kontrola: YAML wczytuje się do tej samej tablicy co JSON (bez „Opis struktury”)
        unset($config[BuilderFile::LEGACY_DESCRIPTION]);
        if (BuilderFile::parse($yaml, $target) !== $config) {
            $io->error('Zapisany YAML nie odpowiada zawartości JSON — nie używaj go.');

            return Command::FAILURE;
        }
        $io->success("Zapisano {$target} — zawartość zgodna z {$path}.");

        return Command::SUCCESS;
    }
}
