<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029213000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Kompilator w historii kompilacji (arduino-cli / platformio); dawne wpisy z zapisanych skryptów kompilacji';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE compile_runs ADD engine VARCHAR(20) DEFAULT NULL');
        $this->addSql("UPDATE compile_runs SET engine = 'arduino-cli'");
        // PlatformIO od 2026-10-24: skrypt zamówienia z nagłówkiem „# Silnik: platformio”
        $this->addSql("UPDATE compile_runs r SET engine = 'platformio' WHERE r.started_at >= '2026-10-24' AND EXISTS (SELECT 1 FROM firmware_build_versions v WHERE v.hash = r.hash AND v.build_script LIKE '%# Silnik: platformio%')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE compile_runs DROP engine');
    }
}
