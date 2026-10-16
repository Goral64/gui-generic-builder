<?php

/**
 * GUI-Generic Builder
 * PanelLoginSubscriber.php — dziennik logowań do panelu
 *
 * HTTP Basic uwierzytelnia każde żądanie osobno, więc udane logowanie zapisywane jest
 * tylko wtedy, gdy poprzednie było dawniej niż LOGIN_INTERVAL — inaczej dziennik
 * zapełniłby się wpisami z każdego kliknięcia.
 *
 * @author Goral64
 */

namespace App\EventSubscriber;

use App\Entity\AdminUser;
use App\Panel\ActivityLogger;
use App\Repository\AdminUserRepository;
use DateTimeImmutable;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

use function sprintf;

final class PanelLoginSubscriber implements EventSubscriberInterface
{
    private const LOGIN_INTERVAL = '-30 minutes';

    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly AdminUserRepository $users,
        private readonly RequestStack $requestStack,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'onLoginSuccess',
            LoginFailureEvent::class => 'onLoginFailure',
        ];
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof AdminUser) {
            return;
        }
        $previous = $user->getLastLoginAt();
        $user->registerLogin($this->requestStack->getCurrentRequest()?->getClientIp());
        $this->users->save($user);

        if ($previous === null || $previous < new DateTimeImmutable(self::LOGIN_INTERVAL)) {
            $this->activity->log('auth.login', $user->getUserIdentifier(), null, $user->getUserIdentifier());
        }
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $login = $event->getPassport()?->getUser()->getUserIdentifier() ?? '(nieznany)';
        $this->activity->log(
            'auth.login_failed',
            $login,
            sprintf('Nieudane logowanie: %s', $event->getException()->getMessageKey()),
            $login,
        );
    }
}
