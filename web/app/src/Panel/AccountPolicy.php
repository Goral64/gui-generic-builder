<?php

/**
 * GUI-Generic Builder
 * AccountPolicy.php — reguły dostępu do zarządzania kontami w panelu
 *
 * Kontami zarządza w panelu wyłącznie supervisor. Konto supervisora może zmieniać tylko ono samo,
 * a rola supervisora nadawana jest wyłącznie z konsoli (app:admin:supervisor).
 *
 * @author Goral64
 */

namespace App\Panel;

use App\Entity\AdminUser;

final class AccountPolicy
{
    public const CONSOLE_ONLY = 'Tę zmianę wykonuje się wyłącznie z konsoli.';

    /**
     * Zakładanie kont oraz włączanie i wyłączanie cudzych.
     */
    public function canManageAccounts(?AdminUser $actor): bool
    {
        return $actor?->isSupervisor() === true;
    }

    /**
     * Zmiana hasła: własnego zawsze, cudzego tylko przez supervisora.
     * Hasła supervisora nie zmieni w panelu nikt poza nim samym.
     */
    public function canChangePassword(?AdminUser $actor, AdminUser $target): bool
    {
        if ($actor === null) {
            return false;
        }
        if ($actor->getUserIdentifier() === $target->getUserIdentifier()) {
            return true;
        }

        return !$target->isSupervisor() && $actor->isSupervisor();
    }

    /**
     * Włączanie i wyłączanie kont — nigdy konta supervisora ani własnego.
     */
    public function canToggle(?AdminUser $actor, AdminUser $target): bool
    {
        if (!$this->canManageAccounts($actor) || $target->isSupervisor()) {
            return false;
        }

        return $actor?->getUserIdentifier() !== $target->getUserIdentifier();
    }
}
