<?php

namespace arduino_cli;

/**
 * @author Goral64
 */
use App\State\StateStore;
use RuntimeException;

class Core
{
    // Rdzenie z bazy (app:arduino:cores), zapasowo cores.json; cores.php (dawny makeCores.sh) — do pierwszego wygenerowania
    private const CORES_FILE_PATH = DATA_DIR . '/cores.php';
    /** @var array<string, array<string, mixed>> */
    private array $cores = [];
    private static ?Core $instance = null;

    private function __construct()
    {
        $this->cores = $this->loadCores();
    }

    public static function fromFile(): self
    {
        if(!self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * @return array<string, array<string, mixed>>
     * @throws RuntimeException
     */
    private function loadCores(): array
    {
        $cores = StateStore::shared()->get(StateStore::ARDUINO_CORES);
        if($cores !== null) {
            /** @var array<string, array<string, mixed>> $cores */
            return $cores;
        }
        // Świeża instalacja: listy rdzeni jeszcze nie ma (generuje ją app:arduino:cores).
        // Pusta lista pozwala uruchomić aplikację — wersje płytek biorą się wtedy ze zmiennych środowiskowych.
        if(!file_exists(self::CORES_FILE_PATH)) {
            return [];
        }

        /** @var array<string, array<string, mixed>> $loadedCores */
        $cores = include self::CORES_FILE_PATH; // @phpstan-ignore include.fileNotFound (plik istnieje tylko do pierwszego wygenerowania cores.json)

        if(!is_array($cores)) {
            throw new RuntimeException('Plik cores.php nie zwraca prawidłowego formatu danych!');
        }

        return $cores;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function getCores(): array
    {
        return self::fromFile()->cores;
    }

    /**
     * @param string $coreName
     * @return string
     */
    public function getInstalled(string $coreName): string
    {
        return isset($this->cores[$coreName]['installed']) && is_string($this->cores[$coreName]['installed'])
            ? $this->cores[$coreName]['installed']
            : '';
    }
}

