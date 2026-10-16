<?php

/**
 * GUI-Generic Builder
 * AdminSupervisorCommand.php — nadanie roli supervisora (wyłącznie z konsoli)
 * @author Goral64
 */

namespace App\Command;

use App\Panel\ActivityLogger;
use App\Repository\AdminUserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:admin:supervisor',
    description: 'Nadaje roli supervisora wskazanemu kontu (rola może należeć tylko do jednego konta)',
)]
class AdminSupervisorCommand extends Command
{
    public function __construct(
        private readonly AdminUserRepository $users,
        private readonly ActivityLogger $activity,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('login', InputArgument::REQUIRED, 'Login konta, które ma zostać supervisorem');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var string $login */
        $login = $input->getArgument('login');
        $user = $this->users->findByUsername($login);
        if ($user === null) {
            $io->error('Nie ma takiego konta.');

            return Command::INVALID;
        }
        if (!$user->isActive()) {
            $io->error('Konto jest wyłączone — najpierw je włącz (app:admin:password --enable).');

            return Command::FAILURE;
        }
        if ($user->isSupervisor()) {
            $io->note("Konto {$login} już jest supervisorem.");

            return Command::SUCCESS;
        }

        $previous = $this->users->findSupervisor();
        if ($previous !== null) {
            $previous->setSupervisor(false);
            $this->users->save($previous);
        }
        $user->setSupervisor(true);
        $this->users->save($user);

        $details = $previous !== null ? "Rola przeniesiona z konta {$previous->getUsername()}." : 'Pierwsze konto nadrzędne.';
        $this->activity->log('admin.supervisor', $login, $details);
        $io->success("Konto {$login} jest teraz supervisorem. {$details}");

        return Command::SUCCESS;
    }
}
