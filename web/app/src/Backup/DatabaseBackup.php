<?php

/**
 * GUI-Generic Builder
 * DatabaseBackup.php — zrzut bazy danych i kopia plików .env, z usuwaniem starych kopii
 * Wymaga dostępu do Dockera — działa w kontenerze scheduler, nie w web.
 * @author Goral64
 */

namespace App\Backup;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

use function basename;
use function chgrp;
use function chmod;
use function chown;
use function date;
use function file_exists;
use function filemtime;
use function filesize;
use function fileowner;
use function filegroup;
use function glob;
use function gzclose;
use function gzopen;
use function gzwrite;
use function is_dir;
use function is_int;
use function mkdir;
use function preg_match;
use function preg_quote;
use function sort;
use function sprintf;
use function str_contains;
use function strlen;
use function substr;
use function time;
use function unlink;

final class DatabaseBackup
{
    /** Zrzut dużej bazy może trwać — limit z zapasem */
    private const TIMEOUT = 3600;

    /** Ostatnia linia poprawnego zrzutu mariadb-dump */
    private const DUMP_FOOTER = 'Dump completed';

    /** Kopie utworzone przez builder: <projekt>-RRRRMMDD-GGMM.sql.gz / .env.tgz — tylko one podlegają usuwaniu */
    private const OWN_FILE = '/^%s-\d{8}-\d{4}\.(sql\.gz|env\.tgz)$/';

    public function __construct(
        #[Autowire('%env(default::DOCKER_PREFIX)%')]
        private readonly ?string $dockerPrefix,
        #[Autowire('%app.backup_dir%')]
        private readonly string $backupDir,
    ) {}

    public function project(): string
    {
        if ($this->dockerPrefix === null || $this->dockerPrefix === '') {
            throw new \RuntimeException('Brak zmiennej DOCKER_PREFIX — nie wiadomo, z którego projektu wykonać kopię');
        }

        return $this->dockerPrefix;
    }

    /**
     * @param list<string> $envFiles pliki .env do dołączenia (pomijane, gdy nie istnieją)
     */
    public function run(bool $includeEnv, int $keepDays, array $envFiles = []): BackupResult
    {
        $stamp = date('Ymd-Hi');
        $dir = $this->backupDir . '/' . date('Y-m-d');
        $this->createDir($dir);

        $dumpFile = $dir . '/' . $this->project() . '-' . $stamp . '.sql.gz';
        $bytes = $this->dump($dumpFile);

        $envFile = null;
        if ($includeEnv && $envFiles !== []) {
            $envFile = $this->archiveEnv($dir . '/' . $this->project() . '-' . $stamp . '.env.tgz', $envFiles);
        }

        return new BackupResult($dumpFile, $envFile, $bytes, $this->rotate($keepDays));
    }

    /**
     * Zrzut bazy strumieniem przez gzip — bez trzymania całości w pamięci.
     */
    private function dump(string $target): int
    {
        $command = 'mariadb-dump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --quick "$MYSQL_DATABASE"';
        $process = new Process(
            ['docker', 'exec', $this->project() . '_db', 'sh', '-c', $command],
            null,
            null,
            null,
            self::TIMEOUT,
        );

        $handle = gzopen($target, 'wb6');
        if ($handle === false) {
            throw new \RuntimeException("Nie można zapisać pliku kopii: {$target}");
        }

        // Ogon strumienia sprawdzany po zakończeniu — potwierdza kompletność zrzutu
        $tail = '';
        $errors = '';
        $process->run(function (string $type, string $buffer) use ($handle, &$tail, &$errors): void {
            if ($type === Process::ERR) {
                $errors .= $buffer;

                return;
            }
            gzwrite($handle, $buffer);
            $tail = substr($tail . $buffer, -200);
        });
        gzclose($handle);

        $size = file_exists($target) ? (int) filesize($target) : 0;
        if (!$process->isSuccessful() || $size === 0) {
            $this->remove($target);

            throw new \RuntimeException('Zrzut bazy nie powiódł się: ' . ($errors !== '' ? $errors : 'kod ' . $process->getExitCode()));
        }
        if (!str_contains($tail, self::DUMP_FOOTER)) {
            $this->remove($target);

            throw new \RuntimeException('Zrzut bazy jest niekompletny (brak stopki „' . self::DUMP_FOOTER . '”) — plik usunięty');
        }

        $this->matchOwner($target);
        chmod($target, 0o600);

        return $size;
    }

    /**
     * Archiwum plików .env — zawierają SETTINGS_ENCRYPTION_KEY, więc prawa 600.
     *
     * @param list<string> $files
     */
    private function archiveEnv(string $target, array $files): ?string
    {
        $existing = [];
        foreach ($files as $file) {
            if (file_exists($file)) {
                $existing[] = $file;
            }
        }
        if ($existing === []) {
            return null;
        }

        // Czytelne nazwy w archiwum zamiast ścieżek z kontenera (run/ggb/build.env, var/www/html/.env)
        $process = new Process([
            'tar', 'czf', $target,
            '--transform', 's|.*/build\.env$|env-projekt|',
            '--transform', 's|.*/html/\.env$|env-web-app|',
            ...$existing,
        ], null, null, null, 120);
        $process->run();
        if (!$process->isSuccessful()) {
            throw new \RuntimeException('Kopia plików .env nie powiodła się: ' . $process->getErrorOutput());
        }

        $this->matchOwner($target);
        chmod($target, 0o600);

        return $target;
    }

    /**
     * Usuwa wyłącznie kopie utworzone przez builder dla tego projektu (wzorzec nazwy),
     * starsze niż zadana liczba dni. Kopie ręczne i kopie drugiej wersji pozostają nietknięte.
     *
     * @return list<string> nazwy usuniętych plików
     */
    public function rotate(int $keepDays): array
    {
        $limit = time() - $keepDays * 86400;
        $pattern = sprintf(self::OWN_FILE, preg_quote($this->project(), '/'));
        $removed = [];

        foreach (glob($this->backupDir . '/*/*') ?: [] as $file) {
            if (preg_match($pattern, basename($file)) !== 1) {
                continue;
            }
            $time = filemtime($file);
            if (is_int($time) && $time < $limit && $this->remove($file)) {
                $removed[] = basename($file);
            }
        }
        sort($removed);

        return $removed;
    }

    private function remove(string $file): bool
    {
        return file_exists($file) && unlink($file);
    }

    private function createDir(string $dir): void
    {
        if (is_dir($dir)) {
            return;
        }
        if (!@mkdir($dir, 0o750, true) && !is_dir($dir)) {
            throw new \RuntimeException("Nie można utworzyć katalogu kopii: {$dir}");
        }
        $this->matchOwner($dir);
    }

    /**
     * Pliki powstają w kontenerze jako root — właściciel katalogu kopii (użytkownik hosta) musi móc nimi zarządzać.
     */
    private function matchOwner(string $path): void
    {
        $uid = @fileowner($this->backupDir);
        $gid = @filegroup($this->backupDir);
        if (is_int($uid) && is_int($gid)) {
            @chown($path, $uid);
            @chgrp($path, $gid);
        }
    }
}
