<?php

/**
 * GUI-Generic Builder
 * SourceBoards.php — płytki zadeklarowane w builder.json źródeł każdego skonfigurowanego trybu
 *
 * @author Goral64
 */

namespace App\Sources;

use App\Settings\SettingsProvider;
use arduino_cli\BoardDeclarations;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function array_unique;
use function array_values;
use function is_file;
use function is_string;

final class SourceBoards
{
    public function __construct(
        private readonly SettingsProvider $settings,
        private readonly Connection $connection,
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    /**
     * Deklaracje płytek trybów, które mają ustawienia i sklonowane źródła.
     *
     * @return array<string, BoardDeclarations> tryb (SourceMode::value) => deklaracje
     */
    public function declarations(): array
    {
        $declarations = [];
        foreach (SourceMode::cases() as $mode) {
            $dir = $mode->sourceDir($this->dataDir);
            if (!$mode->isConfigured($this->settings) || !is_file($dir . '/' . BuilderFile::nameIn($dir))) {
                continue;
            }
            $declarations[$mode->value] = BoardDeclarations::fromConfig(BuilderFile::fromDir($dir) ?? []);
        }

        return $declarations;
    }

    /**
     * FQBN płytek do katalogu: zadeklarowane w trybach, dotychczasowe i płytki istniejących zamówień — stare
     * zamówienia muszą się dalej kompilować (adres bootloadera, układ), nawet gdy firmware wycofa układ.
     *
     * @return list<string>
     */
    public function fqbns(): array
    {
        $fqbns = array_values(BoardDeclarations::LEGACY);
        foreach ($this->connection->fetchFirstColumn(
            "SELECT DISTINCT SUBSTRING_INDEX(board, ':', 3) FROM firmware_builds WHERE board LIKE '%:%:%'",
        ) as $fqbn) {
            if (is_string($fqbn)) {
                $fqbns[] = $fqbn;
            }
        }
        foreach ($this->declarations() as $declaration) {
            foreach ($declaration->boards as $fqbn) {
                $fqbns[] = $fqbn;
            }
        }

        return array_values(array_unique($fqbns));
    }
}
