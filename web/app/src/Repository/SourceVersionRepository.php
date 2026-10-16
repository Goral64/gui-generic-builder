<?php

/**
 * GUI-Generic Builder
 * SourceVersionRepository.php — bieżące wersje źródeł w bazie
 * @author Goral64
 */

namespace App\Repository;

use App\Entity\SourceVersion;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SourceVersion>
 */
class SourceVersionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SourceVersion::class);
    }

    /**
     * Zapisuje wersję instancji. Zwraca true, gdy wersja jest inna niż dotychczas zapisana.
     */
    public function record(string $instance, string $version): bool
    {
        $entity = $this->findOneBy(['instance' => $instance]);
        $changed = true;

        if ($entity === null) {
            $entity = new SourceVersion($instance, $version);
        } else {
            $changed = $entity->confirm($version);
        }

        $this->getEntityManager()->persist($entity);
        $this->getEntityManager()->flush();

        return $changed;
    }

    /**
     * Wszystkie wersje w postaci „instancja => wersja”.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        $versions = [];
        foreach ($this->findBy([], ['instance' => 'ASC']) as $entity) {
            $versions[$entity->getInstance()] = $entity->getVersion();
        }

        return $versions;
    }

    /**
     * Wszystkie wersje z datą ostatniego potwierdzenia w postaci „instancja => [wersja, sprawdzono]”.
     *
     * @return array<string, array{version: string, checkedAt: DateTimeImmutable}>
     */
    public function details(): array
    {
        $versions = [];
        foreach ($this->findBy([], ['instance' => 'ASC']) as $entity) {
            $versions[$entity->getInstance()] = ['version' => $entity->getVersion(), 'checkedAt' => $entity->getCheckedAt()];
        }

        return $versions;
    }
}
