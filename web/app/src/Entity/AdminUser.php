<?php

/**
 * GUI-Generic Builder
 * AdminUser.php — konto administratora panelu
 * @author Goral64
 */

namespace App\Entity;

use App\Repository\AdminUserRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: AdminUserRepository::class)]
#[ORM\Table(name: 'admin_users')]
#[ORM\UniqueConstraint(name: 'uq_admin_users_username', columns: ['username'])]
class AdminUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    /** @phpstan-ignore property.onlyRead (identyfikator nadaje Doctrine) */
    private int $id;

    #[ORM\Column(length: 50)]
    private string $username;

    #[ORM\Column(length: 255)]
    private string $password;

    #[ORM\Column(length: 100)]
    private string $displayName;

    // Konta nie są usuwane, tylko wyłączane — dziennik działań ma zachować odniesienie
    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    // Konto nadrzędne: w panelu może je zmieniać tylko ono samo, rola nadawana wyłącznie z konsoli
    #[ORM\Column(options: ['default' => false])]
    private bool $supervisor = false;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $lastLoginAt = null;

    #[ORM\Column(length: 45, nullable: true)]
    private ?string $lastLoginIp = null;

    public function __construct(string $username, string $password, string $displayName)
    {
        $this->username    = $username;
        $this->password    = $password;
        $this->displayName = $displayName;
        $this->createdAt   = new DateTimeImmutable();
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    /**
     * @return non-empty-string
     */
    public function getUserIdentifier(): string
    {
        /** @var non-empty-string $username */
        $username = $this->username;

        return $username;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): void
    {
        $this->password = $password;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function setDisplayName(string $displayName): void
    {
        $this->displayName = $displayName;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function isSupervisor(): bool
    {
        return $this->supervisor;
    }

    public function setSupervisor(bool $supervisor): void
    {
        $this->supervisor = $supervisor;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastLoginAt(): ?DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function getLastLoginIp(): ?string
    {
        return $this->lastLoginIp;
    }

    public function registerLogin(?string $ip): void
    {
        $this->lastLoginAt = new DateTimeImmutable();
        $this->lastLoginIp = $ip;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return $this->supervisor ? ['ROLE_ADMIN', 'ROLE_SUPERVISOR'] : ['ROLE_ADMIN'];
    }

    public function eraseCredentials(): void {}
}
