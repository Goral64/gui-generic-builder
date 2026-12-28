<?php

/**
 * GUI-Generic Builder
 * BuildStartedCommand.php — zakłada wpis historii przed rozpoczęciem kompilacji
 * Wywoływana przez gui-generic-builder.sh tuż przed uruchomieniem zadania w kontenerze arduino_cli.
 * @author Goral64
 */

namespace App\Command;

use App\Entity\CompileRun;
use App\Platformio\PioBuildScript;
use App\Repository\CompileRunRepository;
use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Sources\SourceMode;
use App\Sources\SuplaDeviceVersion;
use arduino_cli\BoardCatalog;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function file;
use function file_exists;
use function filemtime;
use function defined;
use function is_string;

#[AsCommand(
    name: 'app:build:started',
    description: 'Zapisuje rozpoczęcie kompilacji w historii (tabela compile_runs)',
)]
class BuildStartedCommand extends Command
{
    public function __construct(
        private readonly CompileRunRepository $runs,
        private readonly FirmwareBuildRepository $builds,
        private readonly FirmwareBuildVersionRepository $versions,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('hash', InputArgument::REQUIRED, 'Hash (MD5) kompilacji firmware');
        $this->addOption('file', null, InputOption::VALUE_REQUIRED, 'Plik zadania z kolejki — jego data to czas zlecenia');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $hash = $input->getArgument('hash');
        $hash = is_string($hash) ? $hash : '';

        // Powtórne wywołanie dla tej samej kompilacji nie tworzy drugiego wpisu
        if ($this->runs->findRunning($hash) !== null) {
            $io->text("$hash — przebieg już otwarty, pomijam");

            return Command::SUCCESS;
        }

        $run = new CompileRun($hash);

        // Dane kompilacji są już w firmware_builds (zapisane przy zamówieniu)
        $build = $this->builds->findByHash($hash);
        if ($build !== null) {
            $run->describe(
                $build->getBuilderVer(),
                $build->getGuiVer(),
                SuplaDeviceVersion::fromSourceDir($this->sourceDir($build->getHashUrl()), BoardCatalog::current()->soc($build->getBoard())) ?? '',
                $build->getLang(),
                $build->getMode(),
                $build->getBoard(),
                $build->getBoardModel(),
            );
            // Źródło zapisuje zamówienie przy wersji (formularz / aktualizacja z urządzenia / pobranie)
            $run->setSource($this->versions->findByPath($build->getHashUrl())?->getBuildSource());
        } else {
            $io->warning("Kompilacja $hash nie ma wpisu w firmware_builds — historia bez szczegółów");
        }

        $file = $input->getOption('file');
        if (is_string($file) && $file !== '' && file_exists($file)) {
            $queued = filemtime($file);
            if ($queued !== false) {
                $run->setQueuedAt((new DateTimeImmutable())->setTimestamp($queued));
            }
            // Kompilator z drugiego wiersza skryptu — ten sam znacznik wybiera kontener w kolejce
            $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
            $run->setEngine(($lines[1] ?? '') === PioBuildScript::ENGINE_LINE ? CompileRun::ENGINE_PLATFORMIO : CompileRun::ENGINE_ARDUINO);
        }

        $this->runs->save($run);
        $io->success("$hash — rozpoczęto kompilację");

        return Command::SUCCESS;
    }

    /**
     * Katalog źródeł trybu zamówienia (/, /test, /fork, /fork-test) — GUI_SOURCE_DIR w konsoli to zawsze tryb główny.
     */
    private function sourceDir(string $orderPath): string
    {
        return defined('DATA_DIR') ? SourceMode::fromOrderPath($orderPath)->sourceDir(DATA_DIR) : '';
    }
}
