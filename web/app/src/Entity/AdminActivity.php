<?php

/**
 * GUI-Generic Builder
 * AdminActivity.php — dziennik działań w panelu (ustawienia, konta, logowania, akcje)
 * @author Goral64
 */

namespace App\Entity;

use App\Repository\AdminActivityRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AdminActivityRepository::class)]
#[ORM\Table(name: 'admin_activity')]
#[ORM\Index(name: 'idx_admin_activity_created_at', columns: ['created_at'])]
#[ORM\Index(name: 'idx_admin_activity_actor', columns: ['actor'])]
class AdminActivity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    /** @phpstan-ignore property.onlyRead (identyfikator nadaje Doctrine) */
    private int $id;

    // Login administratora albo „konsola”
    #[ORM\Column(length: 100)]
    private string $actor;

    // Rodzaj działania, np. settings.set, panel.mail_test, auth.login, admin.create
    #[ORM\Column(length: 50)]
    private string $action;

    // Czego dotyczy: klucz ustawienia, login konta itp.
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $subject = null;

    // Szczegóły bez wartości sekretów
    #[ORM\Column(type: 'text', length: 65535, nullable: true)]
    private ?string $details = null;

    #[ORM\Column(length: 45, nullable: true)]
    private ?string $ip = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    public function __construct(string $actor, string $action, ?string $subject = null, ?string $details = null, ?string $ip = null)
    {
        $this->actor     = $actor;
        $this->action    = $action;
        $this->subject   = $subject;
        $this->details   = $details;
        $this->ip        = $ip;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getActor(): string
    {
        return $this->actor;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function getDetails(): ?string
    {
        return $this->details;
    }

    public function getIp(): ?string
    {
        return $this->ip;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
