<?php

/**
 * GUI-Generic Builder
 * DeviceRequestLog.php — zapis nieudanych zapytań urządzeń o aktualizację (tabela device_request_failures)
 * Adresy są publiczne, więc liczba wierszy jest ograniczona, a błąd zapisu nie zmienia odpowiedzi dla urządzenia.
 * @author Goral64
 */

namespace App\Monitoring;

use App\Entity\DeviceRequestFailure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;

use function is_numeric;
use function preg_replace;
use function substr;

final class DeviceRequestLog
{
    public const MAX_ROWS = 5000;

    private const TABLE = 'device_request_failures';
    private const VERSION_LENGTH = 40;

    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Zapisuje wynik, jeśli oznacza niepowodzenie (WAIT, READY i NONE są pomijane).
     */
    public function record(string $hash, string $version, string $result): void
    {
        if (!DeviceRequestFailure::isFailure($result) || $hash === DeviceAccessProbe::HASH) {
            return;
        }
        $version = substr((string) preg_replace('/[^\x20-\x7E]/', '?', $version), 0, self::VERSION_LENGTH);
        try {
            if ($this->repeat($hash, $version, $result) || $this->isFull()) {
                return;
            }
            $now = self::now();
            try {
                $this->connection->insert(self::TABLE, [
                    'hash' => $hash,
                    'gui_ver' => $version,
                    'result' => $result,
                    'attempts' => 1,
                    'first_at' => $now,
                    'last_at' => $now,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Wiersz powstał równolegle
                $this->repeat($hash, $version, $result);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Nie zapisano nieudanego zapytania urządzenia: {message}', ['message' => $e->getMessage()]);
        }
    }

    private function repeat(string $hash, string $version, string $result): bool
    {
        return $this->connection->executeStatement(
            'UPDATE ' . self::TABLE . ' SET attempts = attempts + 1, last_at = ? WHERE hash = ? AND gui_ver = ? AND result = ?',
            [self::now(), $hash, $version, $result],
        ) > 0;
    }

    private function isFull(): bool
    {
        $rows = $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE);

        return is_numeric($rows) && (int) $rows >= self::MAX_ROWS;
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
