<?php

/**
 * GUI-Generic Builder
 * GuiUpdate.php — przebieg aktualizacji źródeł GUI-Generic (historia dla panelu)
 * Skrypty aktualizacji wykonuje automation; tutaj zapisywany jest tylko ich wynik.
 * @author Goral64
 */

namespace App\Entity;

use App\Repository\GuiUpdateRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: GuiUpdateRepository::class)]
#[ORM\Table(name: 'gui_updates')]
#[ORM\Index(name: 'idx_gui_update_at', columns: ['updated_at'])]
class GuiUpdate
{
    public const RESULT_OK = 'ok';

    public const RESULT_ERROR = 'error';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $id; // @phpstan-ignore property.onlyRead (wartość nadaje Doctrine przy zapisie)

    // Instancja źródeł: guiVer, guiVerTest, guiVerFork, guiVerTestFork
    #[ORM\Column(length: 30)]
    private string $instance;

    // Wersja zapisana przed aktualizacją
    #[ORM\Column(length: 20)]
    private string $fromVersion = '';

    // Wersja wykryta w repozytorium
    #[ORM\Column(length: 20)]
    private string $toVersion = '';

    // Skrót commita po aktualizacji (z wyjścia git log)
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $commit = null;

    #[ORM\Column(length: 10)]
    private string $result;

    // Wyjście skryptu aktualizacji (obcięte do rozsądnej długości)
    #[ORM\Column(type: 'text', length: 65535)]
    private string $output;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    public function __construct(string $instance, string $result, string $output)
    {
        $this->instance = $instance;
        $this->result = $result;
        $this->output = $output;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getInstance(): string
    {
        return $this->instance;
    }

    public function getFromVersion(): string
    {
        return $this->fromVersion;
    }

    public function getToVersion(): string
    {
        return $this->toVersion;
    }

    public function getCommit(): ?string
    {
        return $this->commit;
    }

    public function getResult(): string
    {
        return $this->result;
    }

    public function getOutput(): string
    {
        return $this->output;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isFailed(): bool
    {
        return $this->result === self::RESULT_ERROR;
    }

    public function describe(string $fromVersion, string $toVersion, ?string $commit): self
    {
        $this->fromVersion = $fromVersion;
        $this->toVersion = $toVersion;
        $this->commit = $commit;

        return $this;
    }
}
