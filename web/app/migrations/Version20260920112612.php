<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260920112612 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Historia przebiegów kompilacji (compile_runs)';
    }

    public function up(Schema $schema): void
    {
        // Historia przebiegów kompilacji (monitoring w panelu)
        $this->addSql('CREATE TABLE compile_runs (id INT UNSIGNED AUTO_INCREMENT NOT NULL, hash VARCHAR(32) NOT NULL, builder_ver VARCHAR(20) NOT NULL, gui_ver VARCHAR(20) NOT NULL, supla_device_ver VARCHAR(20) NOT NULL, lang VARCHAR(10) NOT NULL, mode VARCHAR(20) NOT NULL, board VARCHAR(100) NOT NULL, board_model VARCHAR(100) NOT NULL, queued_at DATETIME DEFAULT NULL, started_at DATETIME NOT NULL, finished_at DATETIME DEFAULT NULL, duration_seconds INT UNSIGNED DEFAULT NULL, result VARCHAR(20) NOT NULL, error_signature VARCHAR(32) DEFAULT NULL, INDEX idx_started_at (started_at), INDEX idx_hash (hash), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE compile_runs');
    }
}
