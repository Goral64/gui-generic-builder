<?php

/**
 * GUI-Generic Builder
 * AdminUserChecker.php — odmowa logowania dla kont wyłączonych
 * @author Goral64
 */

namespace App\Panel;

use App\Entity\AdminUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class AdminUserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof AdminUser && !$user->isActive()) {
            throw new CustomUserMessageAccountStatusException('Konto jest wyłączone.');
        }
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void {}
}
