<?php
/**
 * GUI-Generic Builder
 * FirmwareBuildVersionRepository.php
 * @author Goral64
 */

namespace App\Repository;

use App\Entity\FirmwareBuildVersion;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class FirmwareBuildVersionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FirmwareBuildVersion::class);
    }

    public function findByPath(string $path): ?FirmwareBuildVersion
    {
        return $this->findOneBy(['path' => $path]);
    }

    /**
     * Status i dane kompilacji prosto z bazy — z pominięciem mapy tożsamości Doctrine, bo zapisuje je inny proces
     * (app:build:set-status), a encja mogła zostać wczytana wcześniej w tym samym żądaniu (OrderStore::save()).
     *
     * @return array{status: string, errorLog: ?string, statusLog: ?string, buildScript: ?string}|null
     */
    public function findBuildData(string $path): ?array
    {
        /** @var array{status: string, errorLog: ?string, statusLog: ?string, buildScript: ?string}|null $row */
        $row = $this->createQueryBuilder('v')
            ->select('v.status, v.errorLog, v.statusLog, v.buildScript')
            ->where('v.path = :path')
            ->setParameter('path', $path)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $row;
    }

    /**
     * Ścieżki i statusy wersji zamówienia, od najnowszej — zapytanie skalarne (bez mapy tożsamości),
     * podstawa wyboru bieżącej wersji zamiast symlinks/<hash>.
     *
     * @return list<array{path: string, status: string}>
     */
    public function findPathsForHash(string $hash): array
    {
        /** @var list<array{path: string, status: string}> $rows */
        $rows = $this->createQueryBuilder('v')
            ->select('v.path, v.status')
            ->where('v.hash = :hash')
            ->setParameter('hash', $hash)
            ->orderBy('v.createdAt', 'DESC')
            ->addOrderBy('v.id', 'DESC')
            ->getQuery()
            ->getArrayResult();

        return $rows;
    }

    /**
     * Hashe zamówień, które mają wersję w jednym z podanych statusów.
     *
     * @param list<string> $statuses
     *
     * @return list<string>
     */
    public function findHashesWithStatus(array $statuses): array
    {
        /** @var list<string> $hashes */
        $hashes = $this->createQueryBuilder('v')
            ->select('DISTINCT v.hash')
            ->where('v.status IN (:statuses)')
            ->setParameter('statuses', $statuses)
            ->getQuery()
            ->getSingleColumnResult();

        return $hashes;
    }

    public function findByHashAndVersion(
        string $hash,
        string $builderVer,
        string $guiVer,
        string $lang,
        bool $testMode,
    ): ?FirmwareBuildVersion {
        return $this->findOneBy([
            'hash'       => $hash,
            'builderVer' => $builderVer,
            'guiVer'     => $guiVer,
            'lang'       => $lang,
            'testMode'   => $testMode,
        ]);
    }

    /**
     * Zwraca najnowszą gotową wersję dla danego hasha (status=ready).
     */
    public function findLatestReadyForHash(string $hash): ?FirmwareBuildVersion
    {
        return $this->createQueryBuilder('v')
            ->where('v.hash = :hash')
            ->andWhere('v.status = :status')
            ->setParameter('hash', $hash)
            ->setParameter('status', 'ready')
            ->orderBy('v.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Zwraca wszystkie wersje dla danego hasha posortowane od najnowszej.
     * @return FirmwareBuildVersion[]
     */
    public function findAllForHash(string $hash): array
    {
        return $this->findBy(['hash' => $hash], ['createdAt' => 'DESC']);
    }

    /**
     * Zwraca wszystkie wersje o podanym statusie.
     * @return FirmwareBuildVersion[]
     */
    public function findAllWithStatus(string $status): array
    {
        return $this->findBy(['status' => $status]);
    }

    public function save(FirmwareBuildVersion $entity, bool $flush = true): void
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

    public function remove(FirmwareBuildVersion $entity, bool $flush = true): void
    {
        $this->getEntityManager()->remove($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Wersje zakończone błędem, których log zawiera podany fragment.
     *
     * @return FirmwareBuildVersion[]
     */
    public function findErrorsContaining(string $fragment): array
    {
        /** @var FirmwareBuildVersion[] */
        return $this->createQueryBuilder('v')
            ->where('v.status = :status')
            ->andWhere('v.errorLog LIKE :fragment')
            ->setParameter('status', 'error')
            ->setParameter('fragment', '%' . addcslashes($fragment, '%_') . '%')
            ->getQuery()
            ->getResult();
    }

    public function incrementDownloads(string $path): void
    {
        $this->createQueryBuilder('v')
            ->update()
            ->set('v.downloads', 'v.downloads + 1')
            ->where('v.path = :path')
            ->setParameter('path', $path)
            ->getQuery()
            ->execute();
    }

    public function incrementInstalls(string $path): void
    {
        $this->createQueryBuilder('v')
            ->update()
            ->set('v.installs', 'v.installs + 1')
            ->where('v.path = :path')
            ->setParameter('path', $path)
            ->getQuery()
            ->execute();
    }
}