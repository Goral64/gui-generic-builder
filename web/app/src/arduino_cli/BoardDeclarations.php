<?php

/**
 * GUI-Generic Builder
 * BoardDeclarations.php — układy obsługiwane przez firmware (sekcja „BOARDS” w builder.json)
 *
 * Format: "BOARDS": { "esp8266": {}, "esp32": { "fqbn": "esp32:esp32:d32" }, "esp32c5": {} } — klucz to układ
 * (identyfikatory jak w polu „soc”), „fqbn” nadpisuje płytkę arduino-cli dobraną przez builder.
 * Bez sekcji obowiązuje dotychczasowa lista siedmiu płytek.
 *
 * @author Goral64
 */

namespace arduino_cli;

use function is_array;
use function is_string;
use function preg_match;
use function strtolower;

final readonly class BoardDeclarations
{
    public const SECTION = 'BOARDS';

    /** Płytki sprzed sekcji BOARDS w builder.json (dawne Board::$validBoards) */
    public const LEGACY = [
        'esp8266' => 'esp8266:esp8266:generic',
        'esp8285' => 'esp8266:esp8266:esp8285',
        'esp32' => 'esp32:esp32:d32',
        'esp32c3' => 'esp32:esp32:esp32c3',
        'esp32c6' => 'esp32:esp32:esp32c6',
        'esp32s2' => 'esp32:esp32:esp32s2',
        'esp32s3' => 'esp32:esp32:esp32s3',
    ];

    /**
     * @param array<string, string> $boards układ => FQBN
     */
    private function __construct(
        public array $boards,
        public bool $declared,
    ) {}

    /**
     * @param array<mixed> $config zawartość builder.json
     */
    public static function fromConfig(array $config): self
    {
        $section = $config[self::SECTION] ?? null;
        if (!is_array($section)) {
            return new self(self::LEGACY, false);
        }
        $boards = [];
        foreach ($section as $soc => $data) {
            $soc = strtolower((string) $soc);
            if (preg_match('/^esp[0-9a-z]+$/', $soc) !== 1) {
                continue;
            }
            $fqbn = is_array($data) && is_string($data['fqbn'] ?? null) ? $data['fqbn'] : self::defaultFqbn($soc);
            if (preg_match('/^[a-z0-9_]+:[a-z0-9_]+:[a-z0-9_]+$/i', $fqbn) === 1) {
                $boards[$soc] = $fqbn;
            }
        }

        return $boards === [] ? new self(self::LEGACY, false) : new self($boards, true);
    }

    /**
     * Płytka arduino-cli dobierana do układu, gdy builder.json nie podaje „fqbn”.
     */
    public static function defaultFqbn(string $soc): string
    {
        return match ($soc) {
            'esp8266' => 'esp8266:esp8266:generic',
            'esp8285' => 'esp8266:esp8266:esp8285',
            default => 'esp32:esp32:' . $soc,
        };
    }
}
