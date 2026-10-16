<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260311201502 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Zwiększ długość kolumny board z 50 do 100 znaków';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE firmware_builds MODIFY board VARCHAR(100) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE firmware_builds MODIFY board VARCHAR(50) NOT NULL');
    }
}
