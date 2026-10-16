<?php

/**
 * GUI-Generic Builder
 * AccountsController.php — konta administratorów panelu
 * @author Goral64
 */

namespace App\Controller\Panel;

use App\Entity\AdminUser;
use App\Notification\AdminNotifier;
use App\Panel\AccountPolicy;
use App\Panel\ActivityLogger;
use App\Repository\AdminUserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

use function preg_match;
use function strlen;
use function trim;

class AccountsController extends AbstractController
{
    public const MIN_PASSWORD_LENGTH = 12;

    public function __construct(
        private readonly AdminUserRepository $users,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ActivityLogger $activity,
        private readonly AdminNotifier $notifier,
        private readonly AccountPolicy $policy,
    ) {}

    #[Route('/konta', name: 'panel_accounts', methods: ['GET'])]
    public function index(): Response
    {
        $current = $this->currentUser();

        return $this->render('panel/accounts.html.twig', [
            'accounts' => $this->users->findAllOrdered(),
            'minPasswordLength' => self::MIN_PASSWORD_LENGTH,
            'canManage' => $this->policy->canManageAccounts($current),
            'current' => $current,
            'consoleOnly' => AccountPolicy::CONSOLE_ONLY,
        ]);
    }

    #[Route('/konta/dodaj', name: 'panel_accounts_add', methods: ['POST'])]
    public function add(Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('panel_accounts', (string) $request->request->get('_token'))) {
            return $this->fail('Nieprawidłowy token formularza — spróbuj ponownie.');
        }
        if (!$this->policy->canManageAccounts($this->currentUser())) {
            return $this->fail('Konta zakłada wyłącznie supervisor.');
        }
        $username = trim((string) $request->request->get('login'));
        $displayName = trim((string) $request->request->get('nazwa'));
        $password = (string) $request->request->get('haslo');

        if (preg_match('/^[a-z0-9._-]{3,50}$/i', $username) !== 1) {
            return $this->fail('Login może zawierać litery, cyfry, kropkę, podkreślenie i myślnik (3–50 znaków).');
        }
        if ($this->users->findByUsername($username) !== null) {
            return $this->fail('Konto o takim loginie już istnieje.');
        }
        if (strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return $this->fail('Hasło musi mieć co najmniej ' . self::MIN_PASSWORD_LENGTH . ' znaków.');
        }

        $user = new AdminUser($username, 'x', $displayName !== '' ? $displayName : $username);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->users->save($user);
        $this->activity->log('admin.create', $username);
        $this->notifier->notify(
            'Nowe konto administratora',
            'Administrator ' . $this->activity->currentActor() . ' utworzył konto ' . $username . '.',
        );
        $this->addFlash('success', 'Konto ' . $username . ' zostało utworzone.');

        return $this->redirectToRoute('panel_accounts');
    }

    #[Route('/konta/haslo', name: 'panel_accounts_password', methods: ['POST'])]
    public function changePassword(Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('panel_accounts', (string) $request->request->get('_token'))) {
            return $this->fail('Nieprawidłowy token formularza — spróbuj ponownie.');
        }
        $user = $this->users->findByUsername(trim((string) $request->request->get('login')));
        $password = (string) $request->request->get('haslo');
        if ($user === null) {
            return $this->fail('Nie ma takiego konta.');
        }
        if (!$this->policy->canChangePassword($this->currentUser(), $user)) {
            return $this->fail($user->isSupervisor()
                ? 'Hasło supervisora może zmienić tylko on sam (albo konsola).'
                : 'Hasła innych kont zmienia wyłącznie supervisor.');
        }
        if (strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return $this->fail('Hasło musi mieć co najmniej ' . self::MIN_PASSWORD_LENGTH . ' znaków.');
        }

        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->users->save($user);
        $this->activity->log('admin.password', $user->getUsername());
        $this->notifier->notify(
            'Zmiana hasła administratora',
            'Administrator ' . $this->activity->currentActor() . ' zmienił hasło konta ' . $user->getUsername() . '.',
        );
        $this->addFlash('success', 'Hasło konta ' . $user->getUsername() . ' zostało zmienione.');

        return $this->redirectToRoute('panel_accounts');
    }

    #[Route('/konta/status', name: 'panel_accounts_status', methods: ['POST'])]
    public function toggle(Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('panel_accounts', (string) $request->request->get('_token'))) {
            return $this->fail('Nieprawidłowy token formularza — spróbuj ponownie.');
        }
        $user = $this->users->findByUsername(trim((string) $request->request->get('login')));
        if ($user === null) {
            return $this->fail('Nie ma takiego konta.');
        }
        $enable = $request->request->getBoolean('wlacz');
        if ($user->isSupervisor()) {
            return $this->fail('Konta supervisora nie można włączać ani wyłączać z panelu. ' . AccountPolicy::CONSOLE_ONLY);
        }
        if (!$this->policy->canToggle($this->currentUser(), $user)) {
            return $this->fail($user->getUsername() === $this->activity->currentActor()
                ? 'Nie można wyłączyć konta, na którym jesteś zalogowany.'
                : 'Kontami zarządza wyłącznie supervisor.');
        }
        if (!$enable && $this->users->countActive() <= 1) {
            return $this->fail('Musi pozostać co najmniej jedno aktywne konto.');
        }

        $user->setActive($enable);
        $this->users->save($user);
        $this->activity->log($enable ? 'admin.enable' : 'admin.disable', $user->getUsername());
        $this->notifier->notify(
            'Konto administratora ' . ($enable ? 'włączone' : 'wyłączone'),
            'Administrator ' . $this->activity->currentActor() . ($enable ? ' włączył' : ' wyłączył') . ' konto ' . $user->getUsername() . '.',
        );
        $this->addFlash('success', 'Konto ' . $user->getUsername() . ($enable ? ' zostało włączone.' : ' zostało wyłączone.'));

        return $this->redirectToRoute('panel_accounts');
    }

    private function currentUser(): ?AdminUser
    {
        $user = $this->getUser();

        return $user instanceof AdminUser ? $user : null;
    }

    private function fail(string $message): RedirectResponse
    {
        $this->addFlash('error', $message);

        return $this->redirectToRoute('panel_accounts');
    }
}
