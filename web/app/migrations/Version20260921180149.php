<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260921180149 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Stan aplikacji w bazie (app_state): katalog Arduino, wynik synchronizacji źródeł, stan usług';
    }

    public function up(Schema $schema): void
    {
        // Dane JSON pod nazwą — zastępują pliki cores.json, boards.json, sources-sync.status.json, runtime/status.json
        $this->addSql('CREATE TABLE app_state (name VARCHAR(64) NOT NULL, data MEDIUMTEXT NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (name)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE app_state');
    }
}
