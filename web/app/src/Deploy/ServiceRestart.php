<?php

/**
 * GUI-Generic Builder
 * ServiceRestart.php — awaryjny restart usług kompilacji (arduino-cli, platformio, automation, scheduler)
 *
 * Panel nie ma dostępu do Dockera, a w awarii scheduler zwykle stoi — zlecenie zapisuje więc sam panel w runtime/,
 * a wykonuje je deploy/watchdog.sh (wywoływany co minutę przez deploy/auto-update.sh z crona na hoście). Ten sam
 * skrypt restartuje usługi sam, gdy scheduler przestaje odpowiadać. Wynik odbiera scheduler po ponownym starcie
 * (dziennik działań i poczta). Pliki w formacie klucz=wartość, czytane też przez bash.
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
use function trim;

final class ServiceRestart
{
    public const REQUEST_FILE = 'restart.request';
    public const RESULT_FILE = 'restart.result';
    public const LOG_FILE = 'restart.log';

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

    /**
     * Zlecenie restartu; zwraca jego identyfikator.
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
     * Zlecenie, którego wyniku scheduler jeszcze nie odebrał: czas zlecenia albo null.
     *
     * @phpstan-impure
     */
    public function pendingSince(): ?int
    {
        $file = $this->dir . '/' . self::REQUEST_FILE;

        return ($this->values(self::REQUEST_FILE)['id'] ?? '') !== '' ? (int) filemtime($file) : null;
    }

    /**
     * Odbiera wynik restartu (usuwa plik wyniku, a zlecenie, gdy wynik go dotyczy). Restart wykonany przez
     * strażnika (bez zlecenia z panelu) ma pusty identyfikator zlecenia.
     *
     * @return array{id: string, actor: string, ok: bool, reason: string, message: string, duration_ms: int, log: string}|null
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

        $started = (int) ($values['started'] ?? 0);
        $finished = (int) ($values['finished'] ?? 0);

        return [
            'id' => $id,
            'actor' => $values['actor'] ?? '',
            'ok' => ($values['ok'] ?? '0') === '1',
            'reason' => $values['reason'] ?? '',
            'message' => $values['message'] ?? '',
            'duration_ms' => $started > 0 && $finished >= $started ? ($finished - $started) * 1000 : 0,
            'log' => $this->logTail(),
        ];
    }

    /**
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
