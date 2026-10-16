<?php

/**
 * GUI-Generic Builder
 * ArduinoClearSketchesCommand.php — usuwanie starych katalogów tymczasowych szkiców (dawniej clearSketch.sh)
 * @author Goral64
 */

namespace App\Command;

use App\Arduino\ArduinoCli;
use App\Settings\SettingsProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function array_filter;
use function count;
use function explode;
use function trim;

#[AsCommand(
    name: 'app:arduino:clear-sketches',
    description: 'Usuwa katalogi tymczasowe szkiców starsze niż compile.sketch_cleanup_minutes',
)]
class ArduinoClearSketchesCommand extends Command
{
    public function __construct(
        private readonly ArduinoCli $cli,
        private readonly SettingsProvider $settings,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $minutes = $this->settings->getInt('compile.sketch_cleanup_minutes');

        // Jak w clearSketch.sh: katalogi arduino-sketch* w /tmp i pamięć podręczna szkiców arduino-cli
        $removed = $this->cli->shell(
            "find /tmp -mindepth 1 -maxdepth 1 -type d -name 'arduino-sketch*' -cmin +{$minutes} -print -exec rm -rf {} + 2>/dev/null; "
            . "find /root/.cache/arduino/sketches -mindepth 1 -maxdepth 1 -type d -cmin +{$minutes} -print -exec rm -rf {} + 2>/dev/null; true",
        );
        $count = count(array_filter(explode("\n", trim($removed))));
        $io->success("Usunięto katalogów szkiców: {$count} (starsze niż {$minutes} min)");

        return Command::SUCCESS;
    }
}
