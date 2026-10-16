<?php

/**
 * GUI-Generic Builder
 * SourceVersion.php — bieżąca wersja źródeł dla jednej instancji (guiVer, builderVer, tryb testowy, fork)
 * Docelowo zastępuje pliki wersji w katalogu danych; na razie zapisywana równolegle z nimi.
 * @author Goral64
 */

namespace App\Entity;

use App\Repository\SourceVersionRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SourceVersionRepository::class)]
#[ORM\Table(name: 'source_versions')]
#[ORM\UniqueConstraint(name: 'uq_source_version_instance', columns: ['instance'])]
class SourceVersion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $id; // @phpstan-ignore property.onlyRead (wartość nadaje Doctrine przy zapisie)

    // Nazwa instancji, zgodna z dotychczasowymi plikami: guiVer, guiVerTest, guiVerFork, guiVerTestFork, builderVer, builderVerTest
    #[ORM\Column(length: 30)]
    private string $instance;

    #[ORM\Column(length: 20)]
    private string $version;

    // Kiedy wersja ostatnio się zmieniła
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $changedAt;

    // Kiedy ostatnio potwierdzono tę wersję (także bez zmiany)
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $checkedAt;

    public function __construct(string $instance, string $version)
    {
        $this->instance = $instance;
        $this->version = $version;
        $this->changedAt = new DateTimeImmutable();
        $this->checkedAt = $this->changedAt;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getInstance(): string
    {
        return $this->instance;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function getChangedAt(): DateTimeImmutable
    {
        return $this->changedAt;
    }

    public function getCheckedAt(): DateTimeImmutable
    {
        return $this->checkedAt;
    }

    /**
     * Potwierdza wersję; datę zmiany aktualizuje tylko wtedy, gdy wersja jest inna niż zapisana.
     *
     * @return bool czy wersja się zmieniła
     */
    public function confirm(string $version): bool
    {
        $this->checkedAt = new DateTimeImmutable();
        if ($version === $this->version) {
            return false;
        }
        $this->version = $version;
        $this->changedAt = $this->checkedAt;

        return true;
    }
}
