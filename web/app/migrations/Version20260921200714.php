<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260921200714 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Taktowanie tylko dla ESP8266: czyszczenie fcpu w zamówieniach ESP32 (ukryte, zaznaczone pole FCPU160)';
    }

    public function up(Schema $schema): void
    {
        // Do kompilacji ESP32 taktowanie nie trafiało (dopinane tylko do płytki ESP8266) — poprawiany jest zapis w zamówieniu
        $this->addSql("UPDATE firmware_builds SET fcpu = '' WHERE board NOT LIKE 'esp8266:%' AND fcpu <> ''");
    }

    public function down(Schema $schema): void
    {
        // Dane nieodwracalne — poprzednia wartość była zawsze ',xtal=160', ale bez znaczenia dla ESP32
    }
}
