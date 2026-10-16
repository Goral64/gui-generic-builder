<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260315154921 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Powiadomienia email o błędach kompilacji: error_signature w firmware_build_versions + tabela build_error_notifications';
    }

    public function up(Schema $schema): void
    {
        // Sygnatura błędu (MD5 znormalizowanego error.log) — do deduplikacji powiadomień
        $this->addSql('ALTER TABLE firmware_build_versions ADD error_signature VARCHAR(32) NULL DEFAULT NULL AFTER status');

        // Tabela śledząca wysłane powiadomienia — UNIQUE(gui_ver, error_signature) blokuje duplikaty
        $this->addSql('CREATE TABLE build_error_notifications (
            id          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
            gui_ver     VARCHAR(20)     NOT NULL,
            error_signature VARCHAR(32) NOT NULL,
            error_excerpt   TEXT        NOT NULL,
            sent_at     DATETIME        NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_notification (gui_ver, error_signature)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE build_error_notifications');
        $this->addSql('ALTER TABLE firmware_build_versions DROP COLUMN error_signature');
    }
}
