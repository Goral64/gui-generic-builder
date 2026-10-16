<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261009202310 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Zgłoszenia problemów z konwerterem konfiguracji starego GUI-Generic (/converter)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE converter_feedback (id INT UNSIGNED AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, description LONGTEXT NOT NULL, forum_nick VARCHAR(64) DEFAULT NULL, dat_file LONGBLOB NOT NULL, dat_size INT UNSIGNED NOT NULL, generation VARCHAR(16) DEFAULT NULL, arch VARCHAR(16) DEFAULT NULL, action_trigger TINYINT NOT NULL, result JSON NOT NULL, builder_version VARCHAR(32) NOT NULL, lang VARCHAR(5) NOT NULL, status VARCHAR(16) NOT NULL, ip_hash VARCHAR(64) NOT NULL, INDEX idx_converter_feedback_created (created_at), INDEX idx_converter_feedback_ip (ip_hash, created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE converter_feedback');
    }
}
