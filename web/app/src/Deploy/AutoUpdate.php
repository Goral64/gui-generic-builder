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
    // Stan wykonania zlecenia (id, started, finished) — zapisuje skrypt na hoście
    public const STATE_FILE = 'auto-update.state';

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
     * Postęp zlecenia, którego wyniku scheduler jeszcze nie odebrał. Panel czyta pliki sam — na czas wdrożenia
     * scheduler jest zatrzymany, a wynik zapisuje dopiero po ponownym starcie.
     *
     * @return array{id: string, state: 'waiting'|'running'|'finished', since: int, log: string}|null
     *
     * @phpstan-impure
     */
    public function progress(): ?array
    {
        $requestFile = $this->dir . '/' . self::REQUEST_FILE;
        $id = $this->values(self::REQUEST_FILE)['id'] ?? '';
        if ($id === '') {
            return null;
        }
        $state = $this->values(self::STATE_FILE);
        if (($state['id'] ?? '') === $id) {
            $finished = (int) ($state['finished'] ?? 0);

            return [
                'id' => $id,
                'state' => $finished > 0 ? 'finished' : 'running',
                'since' => $finished > 0 ? $finished : (int) ($state['started'] ?? 0),
                'log' => $this->logTail(),
            ];
        }
        // Dziennik nowszy od zlecenia bez pliku stanu — zlecenie wykonał skrypt sprzed zapisu stanu
        $requested = (int) filemtime($requestFile);
        $logFile = $this->dir . '/' . self::LOG_FILE;
        if (is_file($logFile) && (int) filemtime($logFile) >= $requested) {
            return null;
        }

        return ['id' => $id, 'state' => 'waiting', 'since' => $requested, 'log' => ''];
    }

    /**
     * Odbiera wynik zakończonej aktualizacji (usuwa plik wyniku, a zlecenie i stan, gdy wynik ich dotyczy).
     *
     * @return array{id: string, actor: string, ok: bool, message: string, duration_ms: int, log: string}|null
     */
    public function takeResult(): ?array
    {
        $file = $this->dir . '/' . self::RESULT_FILE;
        if (!is_file($file)) {
            return null;
        }

        $values = $this->values(self::RESULT_FILE);
        $this->filesystem->remove($file);
        $id = $values['id'] ?? '';
        if ($id !== '' && ($this->values(self::REQUEST_FILE)['id'] ?? '') === $id) {
            $this->filesystem->remove($this->dir . '/' . self::REQUEST_FILE);
        }
        if ($id !== '' && ($this->values(self::STATE_FILE)['id'] ?? '') === $id) {
            $this->filesystem->remove($this->dir . '/' . self::STATE_FILE);
        }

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

    /**
     * Plik runtime/ w formacie klucz=wartość (pusta tablica, gdy go nie ma).
     *
     * @return array<string, string>
     */
    private function values(string $name): array
    {
        $file = $this->dir . '/' . $name;
        $values = [];
        foreach (explode("\n", is_file($file) ? (string) file_get_contents($file) : '') as $line) {
            $pair = explode('=', $line, 2);
            if (count($pair) === 2) {
                $values[trim($pair[0])] = trim($pair[1]);
            }
        }

        return $values;
    }

    private function logTail(): string
    {
        $file = $this->dir . '/' . self::LOG_FILE;
        $lines = is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [];

        return implode("\n", array_slice($lines, -self::LOG_LINES));
    }
}
