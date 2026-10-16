<?php
/**
 * GUI-Generic Builder
 * BuildErrorNotificationRepository.php
 * @author Goral64
 */

namespace App\Repository;

use App\Entity\BuildErrorNotification;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;

class BuildErrorNotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BuildErrorNotification::class);
    }

    /**
     * Sprawdza czy powiadomienie o danej parze (gui_ver, error_signature) już istnieje.
     */
    public function existsByGuiVerAndSignature(string $guiVer, string $signature): bool
    {
        return $this->count(['guiVer' => $guiVer, 'errorSignature' => $signature]) > 0;
    }

    /**
     * Próbuje zapisać powiadomienie. Zwraca true jeśli zapisano (nowe),
     * false jeśli już istnieje (duplikat — UNIQUE constraint).
     */
    public function saveIfNew(BuildErrorNotification $notification): bool
    {
        try {
            $this->getEntityManager()->persist($notification);
            $this->getEntityManager()->flush();
            return true;
        } catch (ORMException|\Exception $e) {
            // Naruszenie UNIQUE — powiadomienie już było wysłane
            $this->getEntityManager()->clear();
            return false;
        }
    }
}
