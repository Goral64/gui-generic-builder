<?php

/**
 * GUI-Generic Builder
 * CatalogStorage.php — zapis katalogu Arduino (rdzenie, płytki) w bazie (tabela app_state)
 * Dawne pliki cores.json i boards.json zostają tylko jako odczyt zapasowy; cores.php i boards.php
 * (sprzed JSON) są usuwane po pierwszym udanym zapisie.
 * @author Goral64
 */

namespace App\Arduino;

use App\State\StateStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

final class CatalogStorage
{
    public const CORES = 'cores';
    public const BOARDS = 'boards';

    /** Nazwa katalogu → nazwa stanu w bazie */
    private const STATES = [
        self::CORES => StateStore::ARDUINO_CORES,
        self::BOARDS => StateStore::ARDUINO_BOARDS,
    ];

    public function __construct(
        private readonly StateStore $state,
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    /**
     * Zapisuje katalog i zwraca nazwę stanu w bazie (do komunikatu).
     *
     * @param array<mixed> $data
     */
    public function save(string $name, array $data): string
    {
        $state = self::STATES[$name] ?? throw new \InvalidArgumentException("Nieznany katalog Arduino: $name");
        $this->state->put($state, $data);
        (new Filesystem())->remove($this->dataDir . '/' . $name . '.php');

        return 'bazie (' . $state . ')';
    }
}
