<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260921130252 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pełna treść error.log w firmware_build_versions (powiadomienia o błędach kompilacji)';
    }

    public function up(Schema $schema): void
    {
        // Pełna treść error.log przy wersji firmware — powiadomienia nie zależą już od pliku na dysku
        $this->addSql('ALTER TABLE firmware_build_versions ADD error_log MEDIUMTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE firmware_build_versions DROP error_log');
    }
}
