<?php

/**
 * GUI-Generic Builder
 * BuilderUpdateRequestCommand.php — zlecenie aktualizacji buildera dla deploy/auto-update.sh na hoście
 * @author Goral64
 */

namespace App\Command;

use App\Deploy\AutoUpdate;
use App\Panel\ActivityLogger;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:builder:update-request',
    description: 'Zleca aktualizację buildera z GitHuba (wykonuje ją deploy/auto-update.sh z crona na hoście)',
)]
class BuilderUpdateRequestCommand extends Command
{
    public function __construct(
        private readonly AutoUpdate $autoUpdate,
        private readonly ActivityLogger $activity,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('actor', null, InputOption::VALUE_REQUIRED, 'Kto zleca (do dziennika)', ActivityLogger::CONSOLE_ACTOR);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var string $actor */
        $actor = $input->getOption('actor');

        if (!$this->autoUpdate->runnerAlive()) {
            $io->error('Na serwerze nie działa deploy/auto-update.sh (brak wpisu w crontabie albo skrypt kończy się błędem) — aktualizacja nie zostanie wykonana');

            return Command::FAILURE;
        }

        $id = $this->autoUpdate->request($actor);
        $this->activity->log('builder.update_requested', $id, null, $actor);
        $io->success("Zlecono aktualizację buildera ({$id}) — skrypt na serwerze wykona ją w ciągu minuty, wynik pojawi się w harmonogramie");

        return Command::SUCCESS;
    }
}
