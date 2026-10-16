<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260917230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Konto supervisora: rola nadawana z konsoli, chroniona przed zmianami innych administratorów';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_users ADD supervisor TINYINT NOT NULL DEFAULT 0 AFTER active');
        // Rolę otrzymuje najstarsze istniejące konto (pierwsze założone z konsoli)
        $this->addSql('UPDATE admin_users SET supervisor = 1 WHERE id = (SELECT * FROM (SELECT MIN(id) FROM admin_users) AS pierwsze)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_users DROP COLUMN supervisor');
    }
}
