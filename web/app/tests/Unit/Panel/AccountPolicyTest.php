<?php

declare(strict_types=1);

namespace Tests\Unit\Panel;

use App\Entity\AdminUser;
use App\Panel\AccountPolicy;
use PHPUnit\Framework\TestCase;

final class AccountPolicyTest extends TestCase
{
    private AccountPolicy $policy;
    private AdminUser $supervisor;
    private AdminUser $admin;
    private AdminUser $other;

    protected function setUp(): void
    {
        $this->policy = new AccountPolicy();
        $this->supervisor = new AdminUser('szef', 'hash', 'Szef');
        $this->supervisor->setSupervisor(true);
        $this->admin = new AdminUser('admin', 'hash', 'Administrator');
        $this->other = new AdminUser('inny', 'hash', 'Inny');
    }

    public function testOnlySupervisorManagesAccounts(): void
    {
        self::assertTrue($this->policy->canManageAccounts($this->supervisor));
        self::assertFalse($this->policy->canManageAccounts($this->admin));
        self::assertFalse($this->policy->canManageAccounts(null));
    }

    public function testEveryoneChangesOwnPassword(): void
    {
        self::assertTrue($this->policy->canChangePassword($this->admin, $this->admin));
        self::assertTrue($this->policy->canChangePassword($this->supervisor, $this->supervisor));
    }

    public function testSupervisorPasswordIsProtectedFromOthers(): void
    {
        self::assertFalse($this->policy->canChangePassword($this->admin, $this->supervisor));
    }

    public function testSupervisorChangesOtherPasswords(): void
    {
        self::assertTrue($this->policy->canChangePassword($this->supervisor, $this->admin));
        self::assertFalse($this->policy->canChangePassword($this->admin, $this->other));
    }

    public function testSupervisorAccountCannotBeToggled(): void
    {
        self::assertFalse($this->policy->canToggle($this->supervisor, $this->supervisor));
        self::assertFalse($this->policy->canToggle($this->admin, $this->supervisor));
    }

    public function testSupervisorTogglesOtherAccounts(): void
    {
        self::assertTrue($this->policy->canToggle($this->supervisor, $this->admin));
        self::assertFalse($this->policy->canToggle($this->admin, $this->other));
    }
}
