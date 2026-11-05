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
}
