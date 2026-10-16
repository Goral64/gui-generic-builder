<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260924193249 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Wersja buildera z pliku config/builder_version.yaml: bez ustawienia builder.version_base i wersji buildera per tryb';
    }

    public function up(Schema $schema): void
    {
        // Wersja buildera i wersja kompilacji są w pliku (jedne dla wszystkich trybów, w bazie builderVer i builderBuildVer)
        $this->addSql("DELETE FROM settings WHERE name = 'builder.version_base'");
        $this->addSql("DELETE FROM source_versions WHERE instance IN ('builderVerTest', 'builderVerFork', 'builderVerTestFork')");
    }

    public function down(Schema $schema): void
    {
        // Wartości były pochodne (baza wersji jest teraz w pliku) — bez przywracania
    }
}
