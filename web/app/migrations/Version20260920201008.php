<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260920201008 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Historia aktualizacji źródeł GUI-Generic (gui_updates)';
    }

    public function up(Schema $schema): void
    {
        // Historia aktualizacji źródeł GUI-Generic (monitoring w panelu)
        $this->addSql('CREATE TABLE gui_updates (id INT UNSIGNED AUTO_INCREMENT NOT NULL, instance VARCHAR(30) NOT NULL, from_version VARCHAR(20) NOT NULL, to_version VARCHAR(20) NOT NULL, commit VARCHAR(20) DEFAULT NULL, result VARCHAR(10) NOT NULL, output TEXT NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_gui_update_at (updated_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE gui_updates');
    }
}
