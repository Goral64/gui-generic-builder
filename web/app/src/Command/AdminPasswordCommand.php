<?php

/**
 * GUI-Generic Builder
 * AdminPasswordCommand.php — zmiana hasła lub stanu konta administratora
 * @author Goral64
 */

namespace App\Command;

use App\Controller\Panel\AccountsController;
use App\Panel\ActivityLogger;
use App\Repository\AdminUserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

use function rtrim;
use function stream_get_contents;
use function strlen;

use const STDIN;

#[AsCommand(
    name: 'app:admin:password',
    description: 'Zmienia hasło konta administratora lub włącza i wyłącza konto',
)]
class AdminPasswordCommand extends Command
{
    public function __construct(
        private readonly AdminUserRepository $users,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ActivityLogger $activity,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('login', InputArgument::REQUIRED, 'Login administratora')
            ->addOption('stdin', null, InputOption::VALUE_NONE, 'Wczytaj hasło ze standardowego wejścia')
            ->addOption('disable', null, InputOption::VALUE_NONE, 'Wyłącz konto')
            ->addOption('enable', null, InputOption::VALUE_NONE, 'Włącz konto');
    }

    private static function askPassword(SymfonyStyle $io, string $label): string
    {
        /** @var string|null $answer */
        $answer = $io->askQuestion((new Question($label))->setHidden(true));

        return (string) $answer;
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

        if ($input->getOption('disable') || $input->getOption('enable')) {
            $enable = (bool) $input->getOption('enable');
            if (!$enable && $user->isSupervisor()) {
                $io->warning('Wyłączasz konto supervisora — rolę przenieś komendą app:admin:supervisor.');
            }
            if (!$enable && $this->users->countActive() <= 1) {
                $io->error('Musi pozostać co najmniej jedno aktywne konto.');

                return Command::FAILURE;
            }
            $user->setActive($enable);
            $this->users->save($user);
            $this->activity->log($enable ? 'admin.enable' : 'admin.disable', $login, 'Zmiana z konsoli.');
            $io->success("Konto {$login} " . ($enable ? 'włączone.' : 'wyłączone.'));

            return Command::SUCCESS;
        }

        $password = $input->getOption('stdin')
            ? rtrim((string) stream_get_contents(STDIN), "\r\n")
            : self::askPassword($io, 'Nowe hasło: ');
        if (strlen($password) < AccountsController::MIN_PASSWORD_LENGTH) {
            $io->error('Hasło musi mieć co najmniej ' . AccountsController::MIN_PASSWORD_LENGTH . ' znaków.');

            return Command::INVALID;
        }

        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->users->save($user);
        $this->activity->log('admin.password', $login, 'Zmiana hasła z konsoli.');
        $io->success("Hasło konta {$login} zostało zmienione.");

        return Command::SUCCESS;
    }
}
