<?php

/**
 * GUI-Generic Builder
 * CompileLimit.php — limit równoległych kompilacji dla automation (runtime/compile.env)
 * Zapisuje go scheduler co minutę z ustawienia compile.max_parallel; instalacja rdzeni Arduino ustawia 0
 * (wstrzymanie kolejki) na czas podmiany rdzeni. MAX_TOTAL (compile.max_total) — wspólny limit z innymi builderami
 * na serwerze (miejsca kompilacji w katalogu współdzielonym, gui-generic-builder.sh).
 * @author Goral64
 */

namespace App\Scheduler;

use App\Settings\SettingsProvider;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

final class CompileLimit
{
    public const RUNTIME_DIR = 'runtime';
    public const COMPILE_ENV = 'compile.env';

    public function __construct(
        private readonly SettingsProvider $settings,
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    /**
     * @param int|null $maxParallel null = z ustawienia compile.max_parallel, 0 = kolejka wstrzymana
     */
    public function write(?int $maxParallel = null): void
    {
        $filesystem = new Filesystem();
        $dir = $this->dataDir . '/' . self::RUNTIME_DIR;
        $filesystem->mkdir($dir, 0777);
        $file = $dir . '/' . self::COMPILE_ENV;
        $filesystem->dumpFile(
            $file,
            'MAX_PARALLEL=' . ($maxParallel ?? $this->settings->getInt('compile.max_parallel')) . "\n"
            . 'MAX_TOTAL=' . $this->settings->getInt('compile.max_total') . "\n",
        );
        $filesystem->chmod($file, 0666);
    }

    /**
     * Wiersze skryptu kompilacji ustawiające JOBS — liczbę procesów kompilatora (arduino-cli --jobs, pio run -j).
     * 0 = rdzenie kontenera kompilacji (limit procesora kontenera, inaczej nproc) podzielone przez liczbę kompilacji
     * w toku w chwili startu (zadania .sh.run, razem z tą): pojedyncza kompilacja dostaje wszystkie rdzenie, a przy
     * kilku naraz procesor nie jest przeciążony wielokrotnie; najmniej 2.
     */
    public static function jobsShell(int $jobs, string $dataDir): string
    {
        if ($jobs > 0) {
            return "JOBS={$jobs}";
        }

        return implode("\n", [
            'JOBS=$(nproc)',
            'if read -r CPU_QUOTA CPU_PERIOD < /sys/fs/cgroup/cpu.max 2>/dev/null && [ "${CPU_QUOTA}" != max ]; then',
            '    JOBS=$(( CPU_QUOTA / CPU_PERIOD ))',
            'fi',
            'RUNNING=$(ls -1 ' . $dataDir . '/*bv*.sh.run 2>/dev/null | wc -l)',
            '[ "${RUNNING}" -ge 1 ] || RUNNING=1',
            'JOBS=$(( JOBS / RUNNING ))',
            '[ "${JOBS}" -ge 2 ] || JOBS=2',
        ]);
    }
}
