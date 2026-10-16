<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260918220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Harmonogram: stan zadań (ostatnie uruchomienie, wynik, zlecenie ręczne z panelu)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE schedule_task_status (
            task              VARCHAR(50)   NOT NULL,
            last_started_at   DATETIME      NULL DEFAULT NULL,
            last_finished_at  DATETIME      NULL DEFAULT NULL,
            last_duration_ms  INT UNSIGNED  NULL DEFAULT NULL,
            last_ok           TINYINT       NULL DEFAULT NULL,
            last_message      TEXT          NULL DEFAULT NULL,
            last_actor        VARCHAR(100)  NULL DEFAULT NULL,
            requested_at      DATETIME      NULL DEFAULT NULL,
            requested_by      VARCHAR(100)  NULL DEFAULT NULL,
            PRIMARY KEY (task)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE schedule_task_status');
    }
}
