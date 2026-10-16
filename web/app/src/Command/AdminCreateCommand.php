<?php

/**
 * GUI-Generic Builder
 * AdminCreateCommand.php — utworzenie konta administratora panelu (pierwsze konto)
 * @author Goral64
 */

namespace App\Command;

use App\Controller\Panel\AccountsController;
use App\Entity\AdminUser;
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

use function preg_match;
use function rtrim;
use function stream_get_contents;
use function strlen;

use const STDIN;

#[AsCommand(
    name: 'app:admin:create',
    description: 'Tworzy konto administratora panelu',
)]
class AdminCreateCommand extends Command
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
            ->addArgument('nazwa', InputArgument::OPTIONAL, 'Nazwa wyświetlana')
            ->addOption('stdin', null, InputOption::VALUE_NONE, 'Wczytaj hasło ze standardowego wejścia');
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
        /** @var string|null $displayName */
        $displayName = $input->getArgument('nazwa');

        if (preg_match('/^[a-z0-9._-]{3,50}$/i', $login) !== 1) {
            $io->error('Login może zawierać litery, cyfry, kropkę, podkreślenie i myślnik (3–50 znaków).');

            return Command::INVALID;
        }
        if ($this->users->findByUsername($login) !== null) {
            $io->error('Konto o takim loginie już istnieje.');

            return Command::INVALID;
        }

        $password = $input->getOption('stdin')
            ? rtrim((string) stream_get_contents(STDIN), "\r\n")
            : self::askPassword($io, 'Hasło: ');

        if (strlen($password) < AccountsController::MIN_PASSWORD_LENGTH) {
            $io->error('Hasło musi mieć co najmniej ' . AccountsController::MIN_PASSWORD_LENGTH . ' znaków.');

            return Command::INVALID;
        }

        $user = new AdminUser($login, 'x', $displayName ?? $login);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        // Pierwsze konto w systemie zostaje supervisorem — kontem nadrzędnym zmienianym tylko z konsoli
        $first = $this->users->findSupervisor() === null;
        $user->setSupervisor($first);
        $this->users->save($user);
        $this->activity->log('admin.create', $login, $first ? 'Pierwsze konto (supervisor) utworzone z konsoli.' : 'Konto utworzone z konsoli.');

        $io->success("Konto {$login} zostało utworzone" . ($first ? ' jako supervisor.' : '.'));

        return Command::SUCCESS;
    }
}
