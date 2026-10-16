<?php

/**
 * GUI-Generic Builder
 * BackupResult.php — wynik pojedynczego przebiegu kopii zapasowej
 * @author Goral64
 */

namespace App\Backup;

final readonly class BackupResult
{
    /**
     * @param string       $databaseFile ścieżka zrzutu bazy
     * @param string|null  $envFile      ścieżka archiwum plików .env (null = pominięte)
     * @param int          $bytes        rozmiar zrzutu bazy
     * @param list<string> $removed      nazwy usuniętych starych kopii
     */
    public function __construct(
        public string $databaseFile,
        public ?string $envFile,
        public int $bytes,
        public array $removed,
    ) {}
}
