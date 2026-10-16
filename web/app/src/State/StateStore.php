<?php

/**
 * GUI-Generic Builder
 * StateStore.php — stan aplikacji w tabeli app_state (dane JSON pod nazwą)
 *
 * Odczyt: najpierw baza, gdy brak — dawny plik w katalogu danych (fallback do sprzątania w P6).
 * Zapis: tylko baza. Działa na DBAL, więc stary kod może z niego korzystać już w App\Kernel::boot(),
 * zanim powstanie kontener (egzemplarz wspólny: setShared()/shared()).
 *
 * @author Goral64
 */

namespace App\State;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function array_key_exists;
use function defined;
use function file_exists;
use function file_get_contents;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

final class StateStore
{
    public const TABLE = 'app_state';

    public const ARDUINO_CORES = 'arduino.cores';

    public const ARDUINO_BOARDS = 'arduino.boards';

    public const SOURCES_SYNC = 'sources.sync_status';

    public const RUNTIME_STATUS = 'runtime.status';

    /** Dawne pliki w katalogu danych — odczyt zapasowy, gdy stanu nie ma jeszcze w bazie */
    public const LEGACY_FILES = [
        self::ARDUINO_CORES => 'cores.json',
        self::ARDUINO_BOARDS => 'boards.json',
        self::SOURCES_SYNC => 'sources-sync.status.json',
        self::RUNTIME_STATUS => 'runtime/status.json',
    ];

    private static ?self $shared = null;

    /** @var array<string, array<mixed>|null> odczyty z bazy w bieżącym procesie */
    private array $cache = [];

    public function __construct(
        private readonly ?Connection $connection,
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    public static function setShared(self $store): void
    {
        self::$shared = $store;
    }

    /**
     * Egzemplarz dla starego kodu. Bez inicjalizacji (np. w testach) — tylko odczyt dawnych plików.
     */
    public static function shared(): self
    {
        return self::$shared ??= new self(null, defined('DATA_DIR') ? (string) \DATA_DIR : '');
    }

    /**
     * Stan z bazy, a gdy go tam nie ma — z dawnego pliku.
     *
     * @return array<mixed>|null
     */
    public function get(string $name): ?array
    {
        return $this->fromDatabase($name) ?? $this->fromLegacyFile($name);
    }

    /**
     * Stan tylko z bazy (null: brak wpisu albo baza niedostępna).
     *
     * @return array<mixed>|null
     */
    public function fromDatabase(string $name): ?array
    {
        if (array_key_exists($name, $this->cache)) {
            return $this->cache[$name];
        }
        if ($this->connection === null) {
            return null;
        }
        try {
            $value = $this->connection->fetchOne('SELECT data FROM ' . self::TABLE . ' WHERE name = ?', [$name]);
        } catch (\Throwable) {
            // Baza niedostępna albo tabela jeszcze nie istnieje (wdrożenie przed migracją) — bez zapamiętywania
            return null;
        }

        return $this->cache[$name] = is_string($value) ? self::decode($value) : null;
    }

    /**
     * Stan z dawnego pliku w katalogu danych.
     *
     * @return array<mixed>|null
     */
    public function fromLegacyFile(string $name): ?array
    {
        $file = self::LEGACY_FILES[$name] ?? null;
        if ($file === null || $this->dataDir === '' || !file_exists($this->dataDir . '/' . $file)) {
            return null;
        }
        $content = file_get_contents($this->dataDir . '/' . $file);

        return $content === false ? null : self::decode($content);
    }

    /**
     * @param array<mixed> $data
     */
    public function put(string $name, array $data): void
    {
        $connection = $this->connection ?? throw new \RuntimeException('Zapis stanu wymaga połączenia z bazą danych');
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');

        $updated = $connection->executeStatement(
            'UPDATE ' . self::TABLE . ' SET data = ?, updated_at = ? WHERE name = ?',
            [$json, $now, $name],
        );
        if ($updated === 0) {
            try {
                $connection->insert(self::TABLE, ['name' => $name, 'data' => $json, 'updated_at' => $now]);
            } catch (UniqueConstraintViolationException) {
                // Wiersz powstał równolegle albo dane się nie zmieniły (MariaDB liczy tylko zmienione wiersze)
                $connection->executeStatement(
                    'UPDATE ' . self::TABLE . ' SET data = ?, updated_at = ? WHERE name = ?',
                    [$json, $now, $name],
                );
            }
        }
        $this->cache[$name] = $data;
    }

    /**
     * Zapomina odczyty z bazy — dla procesów długo działających (scheduler).
     */
    public function reset(): void
    {
        $this->cache = [];
    }

    /**
     * @return array<mixed>|null
     */
    private static function decode(string $json): ?array
    {
        $data = json_decode($json, true);

        return is_array($data) ? $data : null;
    }
}
