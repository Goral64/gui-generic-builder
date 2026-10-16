<?php

/**
 * GUI-Generic Builder
 * AdminUserRepository.php — konta administratorów panelu
 * @author Goral64
 */

namespace App\Repository;

use App\Entity\AdminUser;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AdminUser>
 */
class AdminUserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AdminUser::class);
    }

    public function findByUsername(string $username): ?AdminUser
    {
        return $this->findOneBy(['username' => $username]);
    }

    /**
     * @return list<AdminUser>
     */
    public function findAllOrdered(): array
    {
        return $this->findBy([], ['username' => 'ASC']);
    }

    public function findSupervisor(): ?AdminUser
    {
        return $this->findOneBy(['supervisor' => true]);
    }

    public function countActive(): int
    {
        return $this->count(['active' => true]);
    }

    public function save(AdminUser $user): void
    {
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }
}
