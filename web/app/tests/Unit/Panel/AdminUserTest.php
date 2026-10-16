<?php

declare(strict_types=1);

namespace Tests\Unit\Panel;

use App\Entity\AdminUser;
use PHPUnit\Framework\TestCase;

final class AdminUserTest extends TestCase
{
    public function testNewAccountIsActiveAndHasAdminRole(): void
    {
        $user = new AdminUser('goral', 'hash', 'Goral64');

        self::assertTrue($user->isActive());
        self::assertSame(['ROLE_ADMIN'], $user->getRoles());
        self::assertSame('goral', $user->getUserIdentifier());
        self::assertSame('Goral64', $user->getDisplayName());
        self::assertNull($user->getLastLoginAt());
    }

    public function testRegisterLoginStoresTimeAndAddress(): void
    {
        $user = new AdminUser('goral', 'hash', 'Goral64');
        $user->registerLogin('192.0.2.10');

        self::assertNotNull($user->getLastLoginAt());
        self::assertSame('192.0.2.10', $user->getLastLoginIp());
    }

    public function testSupervisorHasAdditionalRole(): void
    {
        $user = new AdminUser('szef', 'hash', 'Szef');
        self::assertFalse($user->isSupervisor());

        $user->setSupervisor(true);
        self::assertTrue($user->isSupervisor());
        self::assertSame(['ROLE_ADMIN', 'ROLE_SUPERVISOR'], $user->getRoles());
    }

    public function testAccountCanBeDisabled(): void
    {
        $user = new AdminUser('goral', 'hash', 'Goral64');
        $user->setActive(false);

        self::assertFalse($user->isActive());
    }
}
