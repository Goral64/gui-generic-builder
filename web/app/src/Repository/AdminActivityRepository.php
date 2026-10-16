<?php

/**
 * GUI-Generic Builder
 * AdminActivityRepository.php — dziennik działań w panelu
 * @author Goral64
 */

namespace App\Repository;

use App\Entity\AdminActivity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

use function array_map;

/**
 * @extends ServiceEntityRepository<AdminActivity>
 */
class AdminActivityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AdminActivity::class);
    }

    /**
     * @return list<AdminActivity>
     */
    public function findLatest(int $limit = 100, ?string $actor = null, ?string $action = null): array
    {
        $query = $this->createQueryBuilder('a')->orderBy('a.createdAt', 'DESC')->setMaxResults($limit);
        if ($actor !== null && $actor !== '') {
            $query->andWhere('a.actor = :actor')->setParameter('actor', $actor);
        }
        if ($action !== null && $action !== '') {
            // Filtr po rodzaju działania (settings, panel, auth, admin) lub pełnej nazwie
            $query->andWhere('a.action = :action OR a.action LIKE :prefix')
                ->setParameter('action', $action)
                ->setParameter('prefix', $action . '.%');
        }

        /** @var list<AdminActivity> $result */
        $result = $query->getQuery()->getResult();

        return $result;
    }

    /**
     * @return list<string>
     */
    public function distinctActors(): array
    {
        /** @var list<array{actor: string}> $rows */
        $rows = $this->createQueryBuilder('a')->select('DISTINCT a.actor AS actor')->orderBy('a.actor', 'ASC')->getQuery()->getResult();

        return array_map(static fn(array $row): string => $row['actor'], $rows);
    }
}
