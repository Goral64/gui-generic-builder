<?php

declare(strict_types=1);

namespace Tests\Unit\Panel;

use App\Entity\AdminUser;
use App\Panel\AdminUserChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

final class AdminUserCheckerTest extends TestCase
{
    public function testActiveAccountPasses(): void
    {
        $this->expectNotToPerformAssertions();
        (new AdminUserChecker())->checkPreAuth(new AdminUser('goral', 'hash', 'Goral64'));
    }

    public function testDisabledAccountIsRejected(): void
    {
        $user = new AdminUser('goral', 'hash', 'Goral64');
        $user->setActive(false);

        $this->expectException(CustomUserMessageAccountStatusException::class);
        (new AdminUserChecker())->checkPreAuth($user);
    }
}
