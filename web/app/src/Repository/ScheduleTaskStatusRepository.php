<?php

/**
 * GUI-Generic Builder
 * ScheduleTaskStatusRepository.php — stan zadań harmonogramu
 * @author Goral64
 */

namespace App\Repository;

use App\Entity\ScheduleTaskStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ScheduleTaskStatus>
 */
class ScheduleTaskStatusRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ScheduleTaskStatus::class);
    }

    public function get(string $task): ScheduleTaskStatus
    {
        return $this->find($task) ?? new ScheduleTaskStatus($task);
    }

    /**
     * @return array<string, ScheduleTaskStatus>
     */
    public function allByTask(): array
    {
        $result = [];
        foreach ($this->findAll() as $status) {
            $result[$status->getTask()] = $status;
        }

        return $result;
    }

    /**
     * @return list<ScheduleTaskStatus>
     */
    public function findRequested(): array
    {
        /** @var list<ScheduleTaskStatus> $requested */
        $requested = $this->createQueryBuilder('s')
            ->where('s.requestedAt IS NOT NULL')
            ->orderBy('s.requestedAt', 'ASC')
            ->getQuery()
            ->getResult();

        return $requested;
    }

    public function save(ScheduleTaskStatus $status): void
    {
        $this->getEntityManager()->persist($status);
        $this->getEntityManager()->flush();
    }
}
