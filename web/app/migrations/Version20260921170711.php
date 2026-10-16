<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260921170711 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Źródło zlecenia kompilacji (compile_runs.source, firmware_build_versions.build_source)';
    }

    public function up(Schema $schema): void
    {
        // Źródło zlecenia kompilacji: formularz, aktualizacja z urządzenia albo pobranie
        $this->addSql('ALTER TABLE compile_runs ADD source VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE firmware_build_versions ADD build_source VARCHAR(20) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE compile_runs DROP source');
        $this->addSql('ALTER TABLE firmware_build_versions DROP build_source');
    }
}
