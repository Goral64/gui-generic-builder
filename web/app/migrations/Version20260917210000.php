<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260917210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Panel administracyjny: konta administratorów i wspólny dziennik działań (zastępuje setting_changes)';
    }

    public function up(Schema $schema): void
    {
        // Konta panelu — nie są usuwane, tylko wyłączane (dziennik zachowuje odniesienie)
        $this->addSql('CREATE TABLE admin_users (
            id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
            username      VARCHAR(50)   NOT NULL,
            password      VARCHAR(255)  NOT NULL,
            display_name  VARCHAR(100)  NOT NULL,
            active        TINYINT       NOT NULL DEFAULT 1,
            created_at    DATETIME      NOT NULL,
            last_login_at DATETIME      NULL DEFAULT NULL,
            last_login_ip VARCHAR(45)   NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_admin_users_username (username)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci');

        // Dziennik: zmiany ustawień, akcje panelu, logowania, zarządzanie kontami
        $this->addSql('CREATE TABLE admin_activity (
            id         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
            actor      VARCHAR(100)  NOT NULL,
            action     VARCHAR(50)   NOT NULL,
            subject    VARCHAR(100)  NULL DEFAULT NULL,
            details    TEXT          NULL DEFAULT NULL,
            ip         VARCHAR(45)   NULL DEFAULT NULL,
            created_at DATETIME      NOT NULL,
            PRIMARY KEY (id),
            INDEX idx_admin_activity_created_at (created_at),
            INDEX idx_admin_activity_actor (actor)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci');

        // Dotychczasowe zmiany ustawień przenoszone do wspólnego dziennika
        $this->addSql("INSERT INTO admin_activity (actor, action, subject, created_at)
            SELECT actor, CONCAT('settings.', action), name, changed_at FROM setting_changes");
        $this->addSql('DROP TABLE setting_changes');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE setting_changes (
            id         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
            name       VARCHAR(100)  NOT NULL,
            action     VARCHAR(20)   NOT NULL,
            actor      VARCHAR(100)  NOT NULL,
            changed_at DATETIME      NOT NULL,
            PRIMARY KEY (id),
            INDEX idx_setting_changes_changed_at (changed_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci');
        $this->addSql('DROP TABLE admin_activity');
        $this->addSql('DROP TABLE admin_users');
    }
}
