<?php

/**
 * GUI-Generic Builder
 * CompileRunRepository.php — historia przebiegów kompilacji
 * @author Goral64
 */

namespace App\Repository;

use App\Entity\CompileRun;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

use function is_array;
use function is_numeric;
use function round;

/**
 * @extends ServiceEntityRepository<CompileRun>
 */
class CompileRunRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CompileRun::class);
    }

    public function save(CompileRun $run): void
    {
        $this->getEntityManager()->persist($run);
        $this->getEntityManager()->flush();
    }

    /**
     * Ostatni niezamknięty przebieg danej kompilacji — wpis do zamknięcia po jej zakończeniu.
     */
    public function findRunning(string $hash): ?CompileRun
    {
        return $this->findOneBy(
            ['hash' => $hash, 'result' => CompileRun::RESULT_RUNNING],
            ['startedAt' => 'DESC'],
        );
    }

    /**
     * Przebiegi w toku (wszystkie kompilacje aktualnie wykonywane).
     *
     * @return list<CompileRun>
     */
    public function findAllRunning(): array
    {
        return $this->findBy(['result' => CompileRun::RESULT_RUNNING], ['startedAt' => 'ASC']);
    }

    /**
     * Liczba przerwanych przebiegów danej wersji kompilacji (hash + wersja GUI) — limit ponowień.
     */
    public function countInterrupted(string $hash, string $guiVer): int
    {
        return $this->count(['hash' => $hash, 'guiVer' => $guiVer, 'result' => CompileRun::RESULT_INTERRUPTED]);
    }

    /**
     * Przebiegi jednej kompilacji, od najnowszego.
     *
     * @return list<CompileRun>
     */
    public function findForHash(string $hash, int $limit = 50): array
    {
        return $this->findBy(['hash' => $hash], ['startedAt' => 'DESC'], $limit);
    }

    /**
     * Historia od najnowszych; $result filtruje po wyniku (pusty = wszystkie).
     *
     * @return list<CompileRun>
     */
    public function findRecent(int $limit = 100, string $result = ''): array
    {
        $criteria = $result === '' ? [] : ['result' => $result];

        return $this->findBy($criteria, ['startedAt' => 'DESC'], $limit);
    }

    /**
     * Statystyki zakończonych przebiegów od podanego momentu.
     *
     * @return array{total: int, ok: int, error: int, avgSeconds: int}
     */
    public function statsSince(DateTimeImmutable $since): array
    {
        $row = $this->createQueryBuilder('r')
            ->select('COUNT(r.id) AS total')
            ->addSelect('SUM(CASE WHEN r.result = :ok THEN 1 ELSE 0 END) AS ok')
            ->addSelect('SUM(CASE WHEN r.result = :error THEN 1 ELSE 0 END) AS error')
            ->addSelect('AVG(r.durationSeconds) AS avgSeconds')
            ->where('r.startedAt >= :since')
            ->andWhere('r.result != :running')
            ->setParameter('ok', CompileRun::RESULT_OK)
            ->setParameter('error', CompileRun::RESULT_ERROR)
            ->setParameter('running', CompileRun::RESULT_RUNNING)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleResult();

        $row = is_array($row) ? $row : [];

        return [
            'total' => self::toInt($row['total'] ?? null),
            'ok' => self::toInt($row['ok'] ?? null),
            'error' => self::toInt($row['error'] ?? null),
            'avgSeconds' => self::toInt($row['avgSeconds'] ?? null),
        ];
    }

    /** Agregaty Doctrine wracają jako łańcuchy albo null */
    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) round((float) $value) : 0;
    }

    /**
     * Usuwa przebiegi starsze niż podana data. Zwraca liczbę usuniętych wpisów.
     */
    public function deleteOlderThan(DateTimeImmutable $limit): int
    {
        $removed = $this->createQueryBuilder('r')
            ->delete()
            ->where('r.startedAt < :limit')
            ->setParameter('limit', $limit)
            ->getQuery()
            ->execute();

        return self::toInt($removed);
    }
}
