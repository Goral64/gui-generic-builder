<?php

/**
 * GUI-Generic Builder
 * ScheduleTaskStatus.php — stan zadania harmonogramu (ostatnie uruchomienie, zlecenie ręczne)
 * @author Goral64
 */

namespace App\Entity;

use App\Repository\ScheduleTaskStatusRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ScheduleTaskStatusRepository::class)]
#[ORM\Table(name: 'schedule_task_status')]
class ScheduleTaskStatus
{
    // Klucz zadania (App\Scheduler\TaskRegistry), np. clean_bin
    #[ORM\Id]
    #[ORM\Column(length: 50)]
    private string $task;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $lastStartedAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $lastFinishedAt = null;

    #[ORM\Column(type: 'integer', nullable: true, options: ['unsigned' => true])]
    private ?int $lastDurationMs = null;

    // null = jeszcze nie uruchamiane lub w toku
    #[ORM\Column(nullable: true)]
    private ?bool $lastOk = null;

    // Ostatnie linie wyniku (bez sekretów)
    #[ORM\Column(type: 'text', length: 65535, nullable: true)]
    private ?string $lastMessage = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $lastActor = null;

    // Zlecenie „uruchom teraz” z panelu — wykonuje je zadanie co minutę
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $requestedAt = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $requestedBy = null;

    public function __construct(string $task)
    {
        $this->task = $task;
    }

    public function getTask(): string
    {
        return $this->task;
    }

    public function getLastStartedAt(): ?DateTimeImmutable
    {
        return $this->lastStartedAt;
    }

    public function getLastFinishedAt(): ?DateTimeImmutable
    {
        return $this->lastFinishedAt;
    }

    public function getLastDurationMs(): ?int
    {
        return $this->lastDurationMs;
    }

    public function getLastOk(): ?bool
    {
        return $this->lastOk;
    }

    public function getLastMessage(): ?string
    {
        return $this->lastMessage;
    }

    public function getLastActor(): ?string
    {
        return $this->lastActor;
    }

    public function getRequestedAt(): ?DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function getRequestedBy(): ?string
    {
        return $this->requestedBy;
    }

    public function isRunning(): bool
    {
        return $this->lastStartedAt !== null
            && ($this->lastFinishedAt === null || $this->lastFinishedAt < $this->lastStartedAt);
    }

    public function start(string $actor): void
    {
        $this->lastStartedAt = new DateTimeImmutable();
        $this->lastActor = $actor;
        $this->lastOk = null;
    }

    public function finish(bool $ok, string $message, int $durationMs): void
    {
        $this->lastFinishedAt = new DateTimeImmutable();
        $this->lastOk = $ok;
        $this->lastMessage = $message;
        $this->lastDurationMs = $durationMs;
    }

    public function request(string $actor): void
    {
        $this->requestedAt = new DateTimeImmutable();
        $this->requestedBy = $actor;
    }

    public function clearRequest(): void
    {
        $this->requestedAt = null;
        $this->requestedBy = null;
    }
}
