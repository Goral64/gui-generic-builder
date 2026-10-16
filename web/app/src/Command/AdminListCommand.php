<?php

/**
 * GUI-Generic Builder
 * AdminListCommand.php — lista kont administratorów panelu
 * @author Goral64
 */

namespace App\Command;

use App\Repository\AdminUserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:admin:list',
    description: 'Wyświetla konta administratorów panelu',
)]
class AdminListCommand extends Command
{
    public function __construct(
        private readonly AdminUserRepository $users,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rows = [];
        foreach ($this->users->findAllOrdered() as $user) {
            $rows[] = [
                $user->getUsername(),
                $user->getDisplayName(),
                $user->isSupervisor() ? 'supervisor' : 'administrator',
                $user->isActive() ? 'aktywne' : 'wyłączone',
                $user->getLastLoginAt()?->format('Y-m-d H:i') ?? '—',
                $user->getLastLoginIp() ?? '—',
            ];
        }
        (new SymfonyStyle($input, $output))->table(['Login', 'Nazwa', 'Rola', 'Stan', 'Ostatnie logowanie', 'Adres IP'], $rows);

        return Command::SUCCESS;
    }
}
