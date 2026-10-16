<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260922142626 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Taktowanie tylko dla ESP8266: ponowne czyszczenie fcpu po rekompilacjach starych zamówień ESP32';
    }

    public function up(Schema $schema): void
    {
        // Rekompilacja zamówienia zapisanego przed poprawką przywracała taktowanie z zapisanego obiektu (poprawione w buildBin())
        $this->addSql("UPDATE firmware_builds SET fcpu = '' WHERE board NOT LIKE 'esp8266:%' AND fcpu <> ''");
    }

    public function down(Schema $schema): void
    {
        // Dane nieodwracalne — taktowanie nie miało znaczenia dla płytek innych niż ESP8266
    }
}
