<?php

/**
 * GUI-Generic Builder
 * QueuedBuild.php — zlecenie kompilacji odczytane z pliku w katalogu danych
 * Nazwa pliku: [<tryb>_]bv<wersja buildera>_gv<wersja GUI>_<język>_<hash>.sh[.run|.test]
 * (tryb: test, fork, fork-test; tryb główny bez przedrostka)
 * @author Goral64
 */

namespace App\Monitoring;

use function basename;
use function preg_match;
use function str_ends_with;

final readonly class QueuedBuild
{
    /** Zlecenie czeka w kolejce */
    public const STATE_WAITING = 'waiting';

    /** Kompilacja trwa */
    public const STATE_RUNNING = 'running';

    /** Zlecenie testowe — rusza dopiero, gdy kolejka zwykła jest pusta */
    public const STATE_TEST = 'test';

    public function __construct(
        public string $state,
        public string $hash,
        public string $builderVer,
        public string $guiVer,
        public string $lang,
        public int $queuedAt,
    ) {}

    /**
     * @return array{state: string, hash: string, builderVer: string, guiVer: string, lang: string, queuedAt: int}
     */
    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'hash' => $this->hash,
            'builderVer' => $this->builderVer,
            'guiVer' => $this->guiVer,
            'lang' => $this->lang,
            'queuedAt' => $this->queuedAt,
        ];
    }

    public static function fromFile(string $path, int $queuedAt): ?self
    {
        $name = basename($path);
        $state = match (true) {
            str_ends_with($name, '.sh.run') => self::STATE_RUNNING,
            str_ends_with($name, '.sh.test') => self::STATE_TEST,
            str_ends_with($name, '.sh') => self::STATE_WAITING,
            default => null,
        };
        if ($state === null) {
            return null;
        }

        if (preg_match('/^(?:[a-z-]+_)?bv(?<builder>[^_]+)_gv(?<gui>[^_]+)_(?<lang>[^_]+)_(?<hash>[0-9a-f]+)\.sh/', $name, $matches) !== 1) {
            return null;
        }

        return new self($state, $matches['hash'], $matches['builder'], $matches['gui'], $matches['lang'], $queuedAt);
    }
}
