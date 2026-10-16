<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260921155343 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Skrypt (cmd.sh) i log kompilacji (status.log) w firmware_build_versions';
    }

    public function up(Schema $schema): void
    {
        // Skrypt i log kompilacji w bazie — docelowo zamiast plików cmd.sh i status.log w katalogu wersji
        $this->addSql('ALTER TABLE firmware_build_versions ADD status_log MEDIUMTEXT DEFAULT NULL, ADD build_script MEDIUMTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE firmware_build_versions DROP status_log, DROP build_script');
    }
}
