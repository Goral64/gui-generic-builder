<?php

/**
 * GUI-Generic Builder
 * SyncResult.php — wynik synchronizacji jednego repozytorium
 * @author Goral64
 */

namespace App\Sources;

final readonly class SyncResult
{
    public function __construct(
        public string $name,
        public bool $ok,
        public string $message,
    ) {}
}
