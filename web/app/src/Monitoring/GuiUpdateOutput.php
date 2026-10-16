<?php

/**
 * GUI-Generic Builder
 * GuiUpdateOutput.php — odczyt wersji i commita z wyjścia skryptu aktualizacji GUI-Generic
 * Skrypt powstaje w Config\Version::init() i jest wykonywany przez automation.
 * @author Goral64
 */

namespace App\Monitoring;

use function preg_match;

final readonly class GuiUpdateOutput
{
    /**
     * @param string      $fromVersion wersja zapisana przed aktualizacją
     * @param string      $toVersion   wersja wykryta w repozytorium
     * @param string|null $commit      skrót commita po udanej aktualizacji
     * @param string      $fromJson    wersja builder.json zapisana przed aktualizacją
     */
    public function __construct(
        public string $fromVersion,
        public string $toVersion,
        public ?string $commit,
        public string $fromJson = '',
    ) {}

    /**
     * Skrypt wypisuje kolejno:
     *   GUI[ (test)]: <wersja w repozytorium> => <wersja zapisana>
     *   JSON[ (test)]: <wersja builder.json w repozytorium> => <wersja zapisana>
     *   Kod GUI-Generic zaktualizowany: <commit> <opis>   (tylko przy powodzeniu)
     */
    public static function fromScriptOutput(string $output): self
    {
        $from = '';
        $to = '';
        if (preg_match('/^GUI[^:]*:\s*(\S+)\s*=>\s*(\S+)/m', $output, $matches) === 1) {
            $to = $matches[1];
            $from = $matches[2];
        }

        $commit = null;
        if (preg_match('/zaktualizowany:\s*([0-9a-f]{7,40})/i', $output, $matches) === 1) {
            $commit = $matches[1];
        }

        $fromJson = preg_match('/^JSON[^:]*:\s*\S+\s*=>\s*(\S+)/m', $output, $matches) === 1 ? $matches[1] : '';

        return new self($from, $to, $commit, $fromJson);
    }
}
