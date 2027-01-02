<?php

/**
 * GUI-Generic Builder
 * DeviceRequestFailureRepository.php — nieudane zapytania urządzeń o aktualizację
 * @author Goral64
 */

namespace App\Repository;

use App\Entity\DeviceRequestFailure;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

use function is_numeric;

/**
 * @extends ServiceEntityRepository<DeviceRequestFailure>
 */
class DeviceRequestFailureRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DeviceRequestFailure::class);
    }

    /**
     * Od ostatnio widzianych.
     *
     * @return list<DeviceRequestFailure>
     */
    public function findRecent(int $limit = 50): array
    {
        return $this->findBy([], ['lastAt' => 'DESC'], $limit);
    }

    /**
     * Usuwa wpisy niewidziane od podanej daty. Zwraca liczbę usuniętych.
     */
    public function deleteOlderThan(DateTimeImmutable $limit): int
    {
        $removed = $this->createQueryBuilder('f')
            ->delete()
            ->where('f.lastAt < :limit')
            ->setParameter('limit', $limit)
            ->getQuery()
            ->execute();

        return is_numeric($removed) ? (int) $removed : 0;
    }
}
