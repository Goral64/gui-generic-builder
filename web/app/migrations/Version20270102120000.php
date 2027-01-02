<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Nieudane zapytania urządzeń o aktualizację i pobrania bez pliku firmware';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE device_request_failures (id INT UNSIGNED AUTO_INCREMENT NOT NULL, hash VARCHAR(32) NOT NULL, gui_ver VARCHAR(40) NOT NULL, result VARCHAR(10) NOT NULL, attempts INT UNSIGNED NOT NULL, first_at DATETIME NOT NULL, last_at DATETIME NOT NULL, INDEX idx_device_request_last (last_at), UNIQUE INDEX uq_device_request_failure (hash, gui_ver, result), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE device_request_failures');
    }
}
