<?php
/**
 * GUI-Generic Builder
 * CounterRepository.php
 * @author Goral64
 */

namespace App\Repository;

use App\Entity\Counter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Counter>
 */
class CounterRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Counter::class);
    }

    /**
     * Zwraca wartość licznika lub 0 jeśli nie istnieje.
     */
    public function getValue(string $name): int
    {
        return $this->find($name)?->getValue() ?? 0;
    }

    /**
     * Inkrementuje licznik (tworzy jeśli nie istnieje).
     */
    public function increment(string $name): void
    {
        $em = $this->getEntityManager();
        $counter = $this->find($name);
        if ($counter === null) {
            $counter = new Counter();
            $counter->setName($name);
            $em->persist($counter);
        }
        $counter->increment();
        $em->flush();
    }

    /**
     * Synchronizuje wartość licznika z plikiem (migracja danych).
     * Ustawia wartość tylko jeśli jest wyższa niż obecna w DB.
     */
    public function syncValue(string $name, int $value): void
    {
        $em = $this->getEntityManager();
        $counter = $this->find($name);
        if ($counter === null) {
            $counter = new Counter();
            $counter->setName($name);
            $em->persist($counter);
        }
        if ($value > $counter->getValue()) {
            $counter->setValue($value);
        }
        $em->flush();
    }
}