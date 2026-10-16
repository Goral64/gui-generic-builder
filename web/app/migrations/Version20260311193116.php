<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260311193116 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Dodaje liczniki compilations/downloads/installs do firmware_builds';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE firmware_builds
            ADD compilations INT UNSIGNED NOT NULL DEFAULT 0 AFTER status,
            ADD downloads    INT UNSIGNED NOT NULL DEFAULT 0 AFTER compilations,
            ADD installs     INT UNSIGNED NOT NULL DEFAULT 0 AFTER downloads
        ');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE firmware_builds
            DROP COLUMN compilations,
            DROP COLUMN downloads,
            DROP COLUMN installs
        ');
    }
}
