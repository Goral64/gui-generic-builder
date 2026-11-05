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
     * 0 = rdzenie kontenera kompilacji podzielone przez wspólny limit kompilacji: przy pełnej kolejce procesor jest
     * wykorzystany w całości, ale nie przeciążony (bez limitu każda kompilacja bierze wszystkie rdzenie); najmniej 2.
     */
    public static function jobsShell(int $jobs, int $maxTotal): string
    {
        if ($jobs > 0) {
            return "JOBS={$jobs}";
        }

        return 'JOBS=$(( $(nproc) / ' . max(1, $maxTotal) . ' ))' . "\n" . '[ "${JOBS}" -ge 2 ] || JOBS=2';
    }
}
