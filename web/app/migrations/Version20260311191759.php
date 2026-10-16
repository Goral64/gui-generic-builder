<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260311191759 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tworzy tabelę firmware_build_versions — indeks skompilowanych wersji per hash';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('
            CREATE TABLE firmware_build_versions (
                id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
                hash        VARCHAR(32)  NOT NULL,
                builder_ver VARCHAR(20)  NOT NULL DEFAULT \'\',
                gui_ver     VARCHAR(20)  NOT NULL DEFAULT \'\',
                lang        VARCHAR(10)  NOT NULL DEFAULT \'pl\',
                test_mode   TINYINT(1)   NOT NULL DEFAULT 0,
                path        VARCHAR(150) NOT NULL DEFAULT \'\',
                status      VARCHAR(20)  NOT NULL DEFAULT \'wait\',
                downloads   INT UNSIGNED NOT NULL DEFAULT 0,
                installs    INT UNSIGNED NOT NULL DEFAULT 0,
                created_at  DATETIME     NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_path (path),
                UNIQUE KEY uq_version (hash, builder_ver, gui_ver, lang, test_mode),
                INDEX idx_hash (hash),
                CONSTRAINT fk_fbv_hash FOREIGN KEY (hash)
                    REFERENCES firmware_builds (hash) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci
        ');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE firmware_build_versions');
    }
}
