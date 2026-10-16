<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260310171157 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE counters (name VARCHAR(50) NOT NULL, value INT UNSIGNED DEFAULT 0 NOT NULL, PRIMARY KEY (name)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE firmware_builds (hash VARCHAR(32) NOT NULL, hash_url VARCHAR(32) NOT NULL, builder_ver VARCHAR(20) NOT NULL, gui_ver VARCHAR(20) NOT NULL, lang VARCHAR(10) NOT NULL, mode VARCHAR(10) NOT NULL, board VARCHAR(50) NOT NULL, board_model VARCHAR(100) NOT NULL, board_name VARCHAR(150) NOT NULL, board_version VARCHAR(20) NOT NULL, json_board VARCHAR(50) NOT NULL, json_definition LONGTEXT NOT NULL, flash_size VARCHAR(20) NOT NULL, fcpu VARCHAR(20) NOT NULL, flags LONGTEXT NOT NULL, config_option VARCHAR(255) NOT NULL, test_mode TINYINT NOT NULL, options JSON NOT NULL, options_hash VARCHAR(32) NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (hash)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE counters');
        $this->addSql('DROP TABLE firmware_builds');
    }
}
