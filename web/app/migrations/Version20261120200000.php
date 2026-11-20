<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Filesystem\Filesystem;

use function getenv;
use function is_string;
use function preg_match;
use function str_contains;

final class Version20261120200000 extends AbstractMigration
{
    /** Znaki, przy których skrypt kompilacji przerywał się błędem składni (jak App\Firmware\ShellWord) */
    private const SPECIAL = '/[\'"\\\\`$!(){}\[\]<>|&;*?~#\r\n]/';

    public function getDescription(): string
    {
        return 'Ponowna kompilacja zamówień porzuconych po przerwaniach przez nazwę płytki ze znakami specjalnymi powłoki';
    }

    public function up(Schema $schema): void
    {
        // Skrypt kompilacji kończył się błędem składni na nazwie płytki z nawiasami, a kolejka brała to za przerwanie
        // i po trzech próbach porzucała zamówienie. Usunięcie wersji — następne zamówienie skompiluje ją od nowa.
        $dataDir = getenv('DATA_DIR');
        $dataDir = is_string($dataDir) && $dataDir !== '' ? $dataDir : '/app_data';
        $rows = $this->connection->fetchAllAssociative(
            "SELECT v.id, v.path, b.hash, b.hash_url, b.status, b.board_name FROM firmware_build_versions v"
            . " JOIN firmware_builds b ON b.hash = v.hash WHERE v.status = 'error' AND v.error_signature = 'interrupted'",
        );
        foreach ($rows as $row) {
            $name = $row['board_name'];
            $path = $row['path'];
            if (!is_string($name) || !is_string($path) || preg_match(self::SPECIAL, $name) !== 1) {
                continue;
            }
            if ($path !== '' && !str_contains($path, '..')) {
                (new Filesystem())->remove($dataDir . '/' . $path);
            }
            $this->addSql('DELETE FROM firmware_build_versions WHERE id = ?', [$row['id']]);
            if ($row['hash_url'] === $path && $row['status'] === 'error') {
                $this->addSql("UPDATE firmware_builds SET status = 'outdated' WHERE hash = ?", [$row['hash']]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        // Usuniętych wersji nie da się odtworzyć — skompilują się przy następnym zamówieniu
    }
}
