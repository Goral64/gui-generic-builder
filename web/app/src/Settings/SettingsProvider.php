<?php

/**
 * GUI-Generic Builder
 * SettingsProvider.php — odczyt i zapis ustawień runtime
 *
 * Kolejność odczytu: baza danych → zmienna środowiskowa → wartość domyślna.
 * Sekrety tylko z bazy — zmienna środowiskowa służy im wyłącznie jako źródło importu (app:settings:import-env).
 * Wiersz w bazie (także z pustą wartością) ma pierwszeństwo przed zmienną środowiskową.
 * Gdy baza jest niedostępna lub tabela jeszcze nie istnieje (przed migracją), używane są zmienne środowiskowe.
 *
 * @author Goral64
 */

namespace App\Settings;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

use function array_key_exists;
use function getenv;
use function is_string;

final class SettingsProvider
{
    public const TABLE = 'settings';

    /** @var array<string, array{value: string, encrypted: bool}>|null */
    private ?array $rows = null;

    private bool $databaseAvailable = false;

    /** @var array<string, string> klucz => opis problemu */
    private array $problems = [];

    public function __construct(
        private readonly ?Connection $connection,
        private readonly SettingsCatalog $catalog,
        private readonly SecretCipher $cipher,
        private readonly SettingValidator $validator = new SettingValidator(),
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function catalog(): SettingsCatalog
    {
        return $this->catalog;
    }

    public function get(string $key): string
    {
        return $this->resolve($key)[0];
    }

    public function getInt(string $key): int
    {
        return (int) $this->get($key);
    }

    public function getBool(string $key): bool
    {
        return $this->get($key) === '1';
    }

    public function source(string $key): SettingSource
    {
        return $this->resolve($key)[1];
    }

    public function isDatabaseAvailable(): bool
    {
        $this->loadRows();

        return $this->databaseAvailable;
    }

    /**
     * Problemy konfiguracji: brak wymaganych wartości, nieczytelne sekrety.
     *
     * @return array<string, string>
     */
    public function problems(): array
    {
        foreach ($this->catalog->all() as $key => $definition) {
            if ($definition->required && $this->get($key) === '') {
                $this->problems[$key] ??= 'brak wymaganej wartości';
            }
        }

        return $this->problems;
    }

    /**
     * Zwraca wartość po normalizacji (bez zapisu).
     *
     * @throws InvalidSettingValueException
     */
    public function validate(string $key, string $value): string
    {
        return $this->validator->normalize($this->catalog->get($key), $value);
    }

    /**
     * Zapisuje wartość w bazie. Zwraca false, gdy wartość się nie zmieniła.
     * Zapis do dziennika działań należy do wywołującego (panel, komenda konsoli).
     *
     * @throws InvalidSettingValueException
     */
    public function set(string $key, string $value): bool
    {
        $definition = $this->catalog->get($key);
        $value = $this->validator->normalize($definition, $value);
        $current = $this->loadRows()[$key] ?? null;
        if ($current !== null && $this->resolve($key)[0] === $value) {
            return false;
        }

        $encrypted = $definition->secret && $value !== '';
        $stored = $encrypted ? $this->cipher->encrypt($value) : $value;
        $this->requireConnection()->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (name, value, encrypted, updated_at) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value), encrypted = VALUES(encrypted), updated_at = VALUES(updated_at)',
            [$key, $stored, (int) $encrypted, $this->now()],
        );
        $this->reset();

        return true;
    }

    /**
     * Usuwa wartość z bazy — obowiązuje znów zmienna środowiskowa lub wartość domyślna.
     */
    public function remove(string $key): bool
    {
        $this->catalog->get($key);
        $deleted = $this->requireConnection()->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE name = ?', [$key]);
        if ($deleted === 0) {
            return false;
        }
        $this->reset();

        return true;
    }

    public function envValue(SettingDefinition $definition): string
    {
        if ($definition->envVar === null) {
            return '';
        }
        // Symfony Dotenv zapisuje wartości w $_SERVER/$_ENV, Docker — w środowisku procesu
        $value = $_SERVER[$definition->envVar] ?? $_ENV[$definition->envVar] ?? getenv($definition->envVar);

        return is_string($value) ? $value : '';
    }

    public function reset(): void
    {
        $this->rows = null;
        $this->problems = [];
    }

    /**
     * @return array{0: string, 1: SettingSource}
     */
    private function resolve(string $key): array
    {
        $definition = $this->catalog->get($key);
        $rows = $this->loadRows();

        if (array_key_exists($key, $rows)) {
            $row = $rows[$key];
            if (!$row['encrypted']) {
                return [$row['value'], SettingSource::Database];
            }
            try {
                return [$this->cipher->decrypt($row['value']), SettingSource::Database];
            } catch (\RuntimeException $e) {
                $this->problems[$key] = $e->getMessage();
            }
        }

        $env = $definition->secret ? '' : $this->envValue($definition);
        if ($env !== '') {
            return [$env, SettingSource::Environment];
        }

        return [$definition->default, SettingSource::Default];
    }

    /**
     * @return array<string, array{value: string, encrypted: bool}>
     */
    private function loadRows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }
        $this->rows = [];
        if ($this->connection === null) {
            return $this->rows;
        }
        try {
            foreach ($this->connection->fetchAllAssociative('SELECT name, value, encrypted FROM ' . self::TABLE) as $row) {
                /** @var array{name: string, value: string|null, encrypted: int|string} $row */
                $this->rows[$row['name']] = [
                    'value' => (string) $row['value'],
                    'encrypted' => (bool) $row['encrypted'],
                ];
            }
            $this->databaseAvailable = true;
        } catch (\Throwable $e) {
            $this->databaseAvailable = false;
            $this->logger->warning('Ustawienia: baza niedostępna, używam zmiennych środowiskowych: {message}', ['message' => $e->getMessage()]);
        }

        return $this->rows;
    }

    private function requireConnection(): Connection
    {
        return $this->connection ?? throw new \RuntimeException('Zapis ustawień wymaga połączenia z bazą danych');
    }

    private function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
