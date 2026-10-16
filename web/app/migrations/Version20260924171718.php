<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260924171718 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Wersje w ścieżce firmware bv<baza.rewizja>/gv<G-J>: kolumny builder_ver i gui_ver do 40 znaków';
    }

    public function up(Schema $schema): void
    {
        // Wersja źródeł „G-J” (BUILD_VERSION i wersja builder.json) nie mieści się w 20 znakach, np. NEW26.09.24.5-6.1.0
        $this->addSql("ALTER TABLE firmware_builds MODIFY builder_ver VARCHAR(40) NOT NULL, MODIFY gui_ver VARCHAR(40) NOT NULL");
        $this->addSql("ALTER TABLE firmware_build_versions MODIFY builder_ver VARCHAR(40) NOT NULL DEFAULT '', MODIFY gui_ver VARCHAR(40) NOT NULL DEFAULT ''");
        $this->addSql("ALTER TABLE compile_runs MODIFY builder_ver VARCHAR(40) NOT NULL, MODIFY gui_ver VARCHAR(40) NOT NULL");
        $this->addSql("ALTER TABLE build_error_notifications MODIFY gui_ver VARCHAR(40) NOT NULL");
    }

    public function down(Schema $schema): void
    {
        // Bez skracania — dłuższe wartości zostałyby ucięte
    }
}
