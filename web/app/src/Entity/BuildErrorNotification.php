<?php
/**
 * GUI-Generic Builder
 * BuildErrorNotification.php — rekord wysłanego powiadomienia o błędzie kompilacji
 * @author Goral64
 */

namespace App\Entity;

use App\Repository\BuildErrorNotificationRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BuildErrorNotificationRepository::class)]
#[ORM\Table(name: 'build_error_notifications')]
#[ORM\UniqueConstraint(name: 'uq_notification', columns: ['gui_ver', 'error_signature'])]
class BuildErrorNotification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $id;

    // Wersja GUI-Generic której dotyczy błąd
    #[ORM\Column(length: 40)]
    private string $guiVer;

    // MD5 znormalizowanego error.log — klucz deduplikacji
    #[ORM\Column(length: 32)]
    private string $errorSignature;

    // Fragment error.log do treści emaila
    #[ORM\Column(type: 'text', length: 65535)]
    private string $errorExcerpt;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $sentAt;

    public function __construct(string $guiVer, string $errorSignature, string $errorExcerpt)
    {
        $this->guiVer         = $guiVer;
        $this->errorSignature = $errorSignature;
        $this->errorExcerpt   = $errorExcerpt;
        $this->sentAt         = new DateTimeImmutable();
    }

    public function getId(): int { return $this->id; }
    public function getGuiVer(): string { return $this->guiVer; }
    public function getErrorSignature(): string { return $this->errorSignature; }
    public function getErrorExcerpt(): string { return $this->errorExcerpt; }
    public function getSentAt(): DateTimeImmutable { return $this->sentAt; }
}
