<?php

/**
 * GUI-Generic Builder
 * OrderPath.php — ścieżka wersji zamówienia względem katalogu danych: [<tryb>/]bv<…>/gv<…>/<język>/<hash>
 *
 * @author Goral64
 */

namespace App\Sources;

use function array_shift;
use function count;
use function explode;
use function str_starts_with;

final readonly class OrderPath
{
    private function __construct(
        public SourceMode $mode,
        public string $prefix,
        public string $bv,
        public string $gv,
        public string $lang,
        public string $hash,
    ) {}

    /**
     * Rozkłada ścieżkę; null, gdy nie ma czterech członów wersji albo prefiks trybu jest nieznany.
     */
    public static function parse(string $path): ?self
    {
        $parts = explode('/', $path);
        $prefix = '';
        if (!str_starts_with($parts[0], 'bv')) {
            $prefix = (string) array_shift($parts);
        }
        $mode = SourceMode::fromOrderPrefix($prefix);
        if ($mode === null || count($parts) !== 4) {
            return null;
        }
        [$bv, $gv, $lang, $hash] = $parts;

        return new self($mode, $prefix, $bv, $gv, $lang, $hash);
    }
}
