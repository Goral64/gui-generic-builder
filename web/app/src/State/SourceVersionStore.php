<?php

/**
 * GUI-Generic Builder
 * SourceVersionStore.php — bieżące wersje źródeł (guiVer, builderVer…) w tabeli source_versions
 *
 * Używany przez Config\Version przy każdym żądaniu, także przed zbudowaniem kontenera — dlatego DBAL.
 * Odczyt: baza, a gdy brak wpisu — dawny plik w katalogu danych. Zapis: baza; gdy baza jest niedostępna —
 * plik, jak dawniej (bez tego każde żądanie widziałoby różnicę wersji i zlecało aktualizację źródeł).
 *
 * @author Goral64
 */

namespace App\State;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function defined;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function is_string;
use function strtotime;
use function time;
use function trim;

final class SourceVersionStore
{
    public const TABLE = 'source_versions';

    /** Wersja buildera i wersja kompilacji (config/builder_version.yaml) — jedne dla wszystkich trybów */
    public const BUILDER = 'builderVer';
    public const BUILDER_BUILD = 'builderBuildVer';

    /** Instancje: wersje GUI-Generic i pliku builder.json dla trybu głównego, /test i forka oraz wersje buildera */
    public const INSTANCES = [
        'guiVer', 'guiVerTest', 'guiVerFork', 'guiVerTestFork',
        'jsonVer', 'jsonVerTest', 'jsonVerFork', 'jsonVerTestFork',
        self::BUILDER, self::BUILDER_BUILD,
    ];

    /** Potwierdzenie niezmienionej wersji (checked_at) zapisywane najwyżej raz na tyle sekund */
    public const CONFIRM_INTERVAL = 60;

    private static ?self $shared = null;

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
     * Egzemplarz dla starego kodu. Bez inicjalizacji (np. w testach) — tylko dawne pliki.
     */
    public static function shared(): self
    {
        return self::$shared ??= new self(null, defined('DATA_DIR') ? (string) \DATA_DIR : '');
    }

    /**
     * Zapisana wersja: z bazy, a gdy jej tam nie ma (albo baza niedostępna) — z dawnego pliku.
     */
    public function get(string $instance): ?string
    {
        $row = $this->row($instance);
        if ($row !== null) {
            return $row['version'];
        }

        return $this->fromFile($instance);
    }

    /**
     * Zapisuje wersję. Wiersz zmienia się tylko przy innej wersji albo gdy potwierdzenie jest starsze niż
     * CONFIRM_INTERVAL — Config\Version wywołuje to przy każdym żądaniu.
     *
     * @return bool czy wersja się zmieniła
     */
    public function set(string $instance, string $version): bool
    {
        $version = trim($version);
        if ($version === '') {
            return false;
        }
        if ($this->connection === null) {
            return $this->toFile($instance, $version);
        }

        try {
            $row = $this->row($instance, true);
            $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
            if ($row === null) {
                $this->connection->insert(self::TABLE, [
                    'instance' => $instance, 'version' => $version, 'changed_at' => $now, 'checked_at' => $now,
                ]);

                return true;
            }
            if ($row['version'] !== $version) {
                $this->connection->update(
                    self::TABLE,
                    ['version' => $version, 'changed_at' => $now, 'checked_at' => $now],
                    ['instance' => $instance],
                );

                return true;
            }
            if ($row['checkedAt'] < time() - self::CONFIRM_INTERVAL) {
                $this->connection->update(self::TABLE, ['checked_at' => $now], ['instance' => $instance]);
            }

            return false;
        } catch (\Throwable) {
            // Baza niedostępna — wersja w pliku, jak przed przeniesieniem do bazy
            return $this->toFile($instance, $version);
        }
    }

    /**
     * Usuwa zapisaną wersję z bazy (tryb wyłączony w ustawieniach — panel nie pokazuje nieaktualnych wpisów).
     */
    public function remove(string $instance): void
    {
        try {
            $this->connection?->delete(self::TABLE, ['instance' => $instance]);
        } catch (\Throwable) {
            // Baza niedostępna — wpis zostanie, usunie go kolejna synchronizacja
        }
    }

    /**
     * Wersja z dawnego pliku (odczyt zapasowy do sprzątania w P6).
     */
    public function fromFile(string $instance): ?string
    {
        $path = $this->dataDir . '/' . $instance;
        if ($this->dataDir === '' || !file_exists($path)) {
            return null;
        }
        $value = trim((string) file_get_contents($path));

        return $value !== '' ? $value : null;
    }

    /**
     * Wiersz z bazy albo null (brak wpisu, brak połączenia, błąd bazy — chyba że $throw).
     *
     * @return array{version: string, checkedAt: int}|null
     */
    private function row(string $instance, bool $throw = false): ?array
    {
        if ($this->connection === null) {
            return null;
        }
        try {
            $row = $this->connection->fetchAssociative(
                'SELECT version, checked_at FROM ' . self::TABLE . ' WHERE instance = ?',
                [$instance],
            );
        } catch (\Throwable $e) {
            if ($throw) {
                throw $e;
            }

            return null;
        }
        if ($row === false || !is_string($row['version']) || !is_string($row['checked_at'])) {
            return null;
        }
        $checkedAt = strtotime($row['checked_at']);

        return ['version' => $row['version'], 'checkedAt' => $checkedAt === false ? 0 : $checkedAt];
    }

    private function toFile(string $instance, string $version): bool
    {
        if ($this->dataDir === '') {
            return false;
        }
        $changed = $this->fromFile($instance) !== $version;
        file_put_contents($this->dataDir . '/' . $instance, $version);

        return $changed;
    }
}
