<?php
/**
 * GUI-Generic Builder
 * FirmwareBuildRepository.php
 * @author Goral64
 */

namespace App\Repository;

use App\Entity\FirmwareBuild;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

use function preg_match;

/**
 * @extends ServiceEntityRepository<FirmwareBuild>
 */
class FirmwareBuildRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FirmwareBuild::class);
    }

    public function findByHash(string $hash): ?FirmwareBuild
    {
        return $this->find($hash);
    }

    /**
     * Kompilacje, których hash zaczyna się od podanego fragmentu (wyszukiwarka w panelu).
     * Fragment musi być szesnastkowy — inne znaki nie wystąpią w hashu MD5.
     *
     * @return list<FirmwareBuild>
     */
    public function findByHashPrefix(string $prefix, int $limit = 50): array
    {
        if (preg_match('/^[0-9a-f]{1,32}$/', $prefix) !== 1) {
            return [];
        }

        /** @var list<FirmwareBuild> $builds */
        $builds = $this->createQueryBuilder('b')
            ->where('b.hash LIKE :prefix')
            ->setParameter('prefix', $prefix . '%')
            ->orderBy('b.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $builds;
    }

    public function findByHashUrl(string $hashUrl): ?FirmwareBuild
    {
        return $this->findOneBy(['hashUrl' => $hashUrl]);
    }

    public function save(FirmwareBuild $entity, bool $flush = true): void
    {
        $this->getEntityManager()->persist($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }

    public function incrementCompilations(string $hash): void
    {
        $this->createQueryBuilder('b')
            ->update()
            ->set('b.compilations', 'b.compilations + 1')
            ->where('b.hash = :hash')
            ->setParameter('hash', $hash)
            ->getQuery()
            ->execute();
    }

    public function incrementDownloads(string $hash): void
    {
        $this->createQueryBuilder('b')
            ->update()
            ->set('b.downloads', 'b.downloads + 1')
            ->where('b.hash = :hash')
            ->setParameter('hash', $hash)
            ->getQuery()
            ->execute();
    }

    public function incrementInstalls(string $hash): void
    {
        $this->createQueryBuilder('b')
            ->update()
            ->set('b.installs', 'b.installs + 1')
            ->where('b.hash = :hash')
            ->setParameter('hash', $hash)
            ->getQuery()
            ->execute();
    }
}