<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260920203722 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bieżące wersje źródeł GUI-Generic i buildera (source_versions)';
    }

    public function up(Schema $schema): void
    {
        // Bieżące wersje źródeł w bazie (docelowo zamiast plików w katalogu danych)
        $this->addSql('CREATE TABLE source_versions (id INT UNSIGNED AUTO_INCREMENT NOT NULL, instance VARCHAR(30) NOT NULL, version VARCHAR(20) NOT NULL, changed_at DATETIME NOT NULL, checked_at DATETIME NOT NULL, UNIQUE INDEX uq_source_version_instance (instance), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE source_versions');
    }
}
