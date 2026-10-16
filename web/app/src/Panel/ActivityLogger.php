<?php

/**
 * GUI-Generic Builder
 * ActivityLogger.php — zapis działań administratorów i konsoli do dziennika
 * @author Goral64
 */

namespace App\Panel;

use App\Entity\AdminActivity;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

final class ActivityLogger
{
    public const CONSOLE_ACTOR = 'konsola';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RequestStack $requestStack,
        private readonly Security $security,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Zapisuje działanie. Błąd zapisu nie przerywa operacji, którą opisuje.
     */
    public function log(string $action, ?string $subject = null, ?string $details = null, ?string $actor = null): void
    {
        $entry = new AdminActivity(
            $actor ?? $this->currentActor(),
            $action,
            $subject,
            $details,
            $this->requestStack->getCurrentRequest()?->getClientIp(),
        );
        try {
            $this->entityManager->persist($entry);
            $this->entityManager->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Nie zapisano wpisu dziennika ({action}): {message}', ['action' => $action, 'message' => $e->getMessage()]);
        }
    }

    public function currentActor(): string
    {
        return $this->security->getUser()?->getUserIdentifier() ?? self::CONSOLE_ACTOR;
    }
}
