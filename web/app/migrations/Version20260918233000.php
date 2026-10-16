<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

use function file_get_contents;
use function getenv;
use function is_file;
use function is_string;
use function trim;

final class Version20260918233000 extends AbstractMigration
{
    private const COUNTERS = ['generated', 'downloaded', 'installed'];

    public function getDescription(): string
    {
        return 'Liczniki statystyk wyłącznie w bazie: jednorazowe wyrównanie z plikami app_data (większa wartość)';
    }

    public function up(Schema $schema): void
    {
        // Pliki liczników były zapisywane bez blokady i mogły się wyzerować, zapis do bazy mógł się nie udać
        // przy niedostępnej bazie — obowiązuje większa z dwóch wartości
        $dataDir = getenv('DATA_DIR');
        $dataDir = is_string($dataDir) && $dataDir !== '' ? $dataDir : '/app_data';
        foreach (self::COUNTERS as $name) {
            $file = $dataDir . '/' . $name;
            $value = is_file($file) ? (int) trim((string) file_get_contents($file)) : 0;
            $this->addSql(
                'INSERT INTO counters (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = GREATEST(value, VALUES(value))',
                [$name, $value],
            );
        }
    }

    public function down(Schema $schema): void
    {
        // Wartości przed wyrównaniem nie są przechowywane — brak cofnięcia
    }
}
