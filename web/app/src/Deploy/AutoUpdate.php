<?php

/**
 * GUI-Generic Builder
 * AutoUpdate.php — aktualizacja buildera na zlecenie z panelu lub harmonogramu
 *
 * Kontener nie wdraża sam: deploy.sh zatrzymuje scheduler, a klucz do GitHuba jest na hoście. Zadanie
 * harmonogramu zostawia zlecenie w runtime/, a deploy/auto-update.sh (cron użytkownika na hoście) je wykonuje
 * i zapisuje wynik, który odbiera scheduler. Pliki w formacie klucz=wartość, czytane też przez bash.
 *
 * @author Goral64
 */

namespace App\Deploy;

use App\Scheduler\CompileLimit;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

use function array_slice;
use function bin2hex;
use function count;
use function date;
use function explode;
use function file;
use function file_get_contents;
use function filemtime;
use function implode;
use function is_file;
use function random_bytes;
use function str_replace;
use function time;
use function trim;

final class AutoUpdate
{
    public const REQUEST_FILE = 'auto-update.request';
    // Znacznik życia skryptu na hoście (zapisywany co minutę)
    public const RUNNER_FILE = 'auto-update.runner';
    public const RESULT_FILE = 'auto-update.result';
    public const LOG_FILE = 'auto-update.log';

    // Cron uruchamia skrypt co minutę — dłuższa przerwa oznacza, że nie działa
    private const RUNNER_ALIVE_SECONDS = 180;
    private const LOG_LINES = 40;

    private readonly Filesystem $filesystem;
    private readonly string $dir;

    public function __construct(
        #[Autowire('%app.data_dir%')]
        string $dataDir,
    ) {
        $this->filesystem = new Filesystem();
        $this->dir = $dataDir . '/' . CompileLimit::RUNTIME_DIR;
    }

    public function runnerAlive(): bool
    {
        $file = $this->dir . '/' . self::RUNNER_FILE;

        return is_file($file) && time() - (int) filemtime($file) < self::RUNNER_ALIVE_SECONDS;
    }

    /**
     * Zlecenie aktualizacji; zwraca jego identyfikator.
     */
    public function request(string $actor): string
    {
        $id = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
        $this->filesystem->mkdir($this->dir, 0777);
        $file = $this->dir . '/' . self::REQUEST_FILE;
        $this->filesystem->dumpFile($file, "id={$id}\nactor=" . str_replace("\n", ' ', $actor) . "\n");
        $this->filesystem->chmod($file, 0666);

        return $id;
    }

    /**
     * Odbiera wynik zakończonej aktualizacji (usuwa plik wyniku).
     *
     * @return array{id: string, actor: string, ok: bool, message: string, duration_ms: int, log: string}|null
     */
    public function takeResult(): ?array
    {
        $file = $this->dir . '/' . self::RESULT_FILE;
        if (!is_file($file)) {
            return null;
        }

        $values = [];
        foreach (explode("\n", (string) file_get_contents($file)) as $line) {
            $pair = explode('=', $line, 2);
            if (count($pair) === 2) {
                $values[trim($pair[0])] = trim($pair[1]);
            }
        }
        $this->filesystem->remove($file);

        $started = (int) ($values['started'] ?? 0);
        $finished = (int) ($values['finished'] ?? 0);

        return [
            'id' => $values['id'] ?? '',
            'actor' => $values['actor'] ?? '',
            'ok' => ($values['ok'] ?? '0') === '1',
            'message' => $values['message'] ?? '',
            'duration_ms' => $started > 0 && $finished >= $started ? ($finished - $started) * 1000 : 0,
            'log' => $this->logTail(),
        ];
    }

    private function logTail(): string
    {
        $file = $this->dir . '/' . self::LOG_FILE;
        $lines = is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [];

        return implode("\n", array_slice($lines, -self::LOG_LINES));
    }
}
