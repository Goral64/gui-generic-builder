<?php

/**
 * GUI-Generic Builder
 * GuiUpdateRepository.php — historia aktualizacji źródeł GUI-Generic
 * @author Goral64
 */

namespace App\Repository;

use App\Entity\GuiUpdate;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

use function is_numeric;

/**
 * @extends ServiceEntityRepository<GuiUpdate>
 */
class GuiUpdateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GuiUpdate::class);
    }

    public function save(GuiUpdate $update): void
    {
        $this->getEntityManager()->persist($update);
        $this->getEntityManager()->flush();
    }

    /**
     * Historia od najnowszych.
     *
     * @return list<GuiUpdate>
     */
    public function findRecent(int $limit = 50): array
    {
        return $this->findBy([], ['updatedAt' => 'DESC'], $limit);
    }

    /**
     * Usuwa wpisy starsze niż podana data. Zwraca liczbę usuniętych.
     */
    public function deleteOlderThan(DateTimeImmutable $limit): int
    {
        $removed = $this->createQueryBuilder('u')
            ->delete()
            ->where('u.updatedAt < :limit')
            ->setParameter('limit', $limit)
            ->getQuery()
            ->execute();

        return is_numeric($removed) ? (int) $removed : 0;
    }
}
