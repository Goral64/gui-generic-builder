<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260917180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ustawienia runtime: tabela settings i dziennik zmian setting_changes';
    }

    public function up(Schema $schema): void
    {
        // Wartości ustawień (App\Settings\SettingsProvider); sekrety zaszyfrowane (encrypted = 1)
        $this->addSql('CREATE TABLE settings (
            name        VARCHAR(100)    NOT NULL,
            value       TEXT            NOT NULL,
            encrypted   TINYINT         NOT NULL DEFAULT 0,
            updated_at  DATETIME        NOT NULL,
            PRIMARY KEY (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci');

        // Kto i kiedy zmienił ustawienie — bez wartości
        $this->addSql('CREATE TABLE setting_changes (
            id          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
            name        VARCHAR(100)    NOT NULL,
            action      VARCHAR(20)     NOT NULL,
            actor       VARCHAR(100)    NOT NULL,
            changed_at  DATETIME        NOT NULL,
            PRIMARY KEY (id),
            INDEX idx_setting_changes_changed_at (changed_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE setting_changes');
        $this->addSql('DROP TABLE settings');
    }
}
