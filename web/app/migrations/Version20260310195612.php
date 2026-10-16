<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260310195612 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Dodaje kolumnę status do tabeli firmware_builds';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE firmware_builds ADD status VARCHAR(20) NOT NULL DEFAULT 'wait' AFTER hash_url");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE firmware_builds DROP COLUMN status');
    }
}
