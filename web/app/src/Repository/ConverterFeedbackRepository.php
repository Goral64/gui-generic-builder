<?php

/**
 * GUI-Generic Builder
 * ConverterFeedbackRepository.php — zgłoszenia problemów z konwerterem konfiguracji
 * @author Goral64
 */

namespace App\Repository;

use App\Entity\ConverterFeedback;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

use function is_numeric;

/**
 * @extends ServiceEntityRepository<ConverterFeedback>
 */
class ConverterFeedbackRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ConverterFeedback::class);
    }

    public function save(ConverterFeedback $feedback): void
    {
        $this->getEntityManager()->persist($feedback);
        $this->getEntityManager()->flush();
    }

    public function remove(ConverterFeedback $feedback): void
    {
        $this->getEntityManager()->remove($feedback);
        $this->getEntityManager()->flush();
    }

    /** Liczba zgłoszeń z danego adresu (skrótu IP) od podanej chwili — limit zgłoszeń. */
    public function countSince(string $ipHash, DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('f')
            ->select('COUNT(f.id)')
            ->where('f.ipHash = :ip')
            ->andWhere('f.createdAt >= :since')
            ->setParameter('ip', $ipHash)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<ConverterFeedback>
     */
    public function findLatest(int $limit, string $status = ''): array
    {
        $query = $this->createQueryBuilder('f')->orderBy('f.id', 'DESC')->setMaxResults($limit);
        if ($status !== '') {
            $query->where('f.status = :status')->setParameter('status', $status);
        }
        /** @var list<ConverterFeedback> $result */
        $result = $query->getQuery()->getResult();

        return $result;
    }

    public function deleteOlderThan(DateTimeImmutable $limit): int
    {
        $removed = $this->createQueryBuilder('f')
            ->delete()
            ->where('f.createdAt < :limit')
            ->setParameter('limit', $limit)
            ->getQuery()
            ->execute();

        return is_numeric($removed) ? (int) $removed : 0;
    }
}
