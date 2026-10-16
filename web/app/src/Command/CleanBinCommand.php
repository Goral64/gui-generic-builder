<?php
/**
 * GUI-Generic Builder
 * CleanBinCommand.php — usuwa katalogi firmware zamówień, które nie są aktywne
 * Aktywne zamówienie: ma w bazie wersję „ready”, „error” albo „wait” (od P5 skrypt kompilacji nie tworzy symlinków),
 * zapasowo żywy symlinks/<hash>. Wersje „error” zostają — status jest potrzebny app:build:notify-errors,
 * a ich katalogi sprząta app:maintenance:clear-errors.
 * Odpowiednik skryptu cleanBin.sh z integracją bazy danych.
 * @author Goral64
 */

namespace App\Command;

use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function array_merge;
use function basename;
use function glob;
use function is_dir;
use function ltrim;
use function str_replace;
use function strlen;

#[AsCommand(
    name: 'app:maintenance:clean-bin',
    description: 'Usuwa katalogi firmware nieaktywnych zamówień (wg bazy, zapasowo symlink) oraz czyści hash_url w bazie danych',
)]
class CleanBinCommand extends Command
{
    public function __construct(
        private readonly FirmwareBuildRepository $firmwareBuildRepository,
        private readonly FirmwareBuildVersionRepository $versionRepository,
        #[Autowire('%env(DATA_DIR)%')] private readonly string $dataDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Tryb testowy — bez usuwania plików i zmian w bazie');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        $io->title('Czyszczenie katalogów firmware nieaktywnych zamówień');
        if ($dryRun) {
            $io->note('Tryb testowy (dry-run) — brak zmian na dysku i w bazie');
        }

        // Wzorce katalogów z hashami (32 znaki) — zgodnie z cleanBin.sh
        $patterns = [
            $this->dataDir . '/bv*/*/*',
            $this->dataDir . '/bv*/*/*/*',
            $this->dataDir . '/test/bv*/*/*',
            $this->dataDir . '/test/bv*/*/*/*',
        ];

        $dirs = [];
        foreach ($patterns as $pattern) {
            $dirs = array_merge($dirs, glob($pattern) ?: []);
        }

        $removed = 0;
        $dbCleared = 0;
        $errors = 0;
        $active = $this->activeHashes();

        foreach ($dirs as $dir) {
            if (!is_dir($dir) || strlen(basename($dir)) !== 32) {
                continue;
            }

            $hash = basename($dir);

            if (isset($active[$hash]) || $this->hasActiveSymlink($hash)) {
                continue;
            }

            $io->text("Katalog nieaktywnego zamówienia: $dir");

            if (!$dryRun) {
                if (!$this->removeDir($dir)) {
                    $io->warning("Nie udało się usunąć katalogu: $dir");
                    $errors++;
                    continue;
                }
            }
            $removed++;

            // Ścieżka relative usuniętego katalogu
            $relPath = ltrim(str_replace($this->dataDir, '', $dir), '/');

            // Aktualizuj firmware_build_versions — ustaw status outdated dla tej wersji
            $version = $this->versionRepository->findByPath($relPath);
            if ($version !== null && !$dryRun) {
                $version->setStatus('outdated');
                $this->versionRepository->save($version);
            }

            // Wyczyść hash_url i status w firmware_builds jeśli wskazywał na ten katalog
            $entity = $this->firmwareBuildRepository->findByHash($hash);
            if ($entity !== null && $entity->getHashUrl() === $relPath) {
                if (!$dryRun) {
                    $entity->setHashUrl('')->setStatus('outdated');
                    $this->firmwareBuildRepository->save($entity);
                }
                $dbCleared++;
            }
        }

        $io->success("Usunięto katalogów: $removed | zaktualizowano w DB: $dbCleared | błędów: $errors");

        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Hashe zamówień z wersją „ready”, „error” albo „wait” — jedno zapytanie zamiast jednego na katalog.
     *
     * @return array<string, true>
     */
    private function activeHashes(): array
    {
        $active = [];
        foreach ($this->versionRepository->findHashesWithStatus(['ready', 'error', 'wait']) as $hash) {
            $active[$hash] = true;
        }

        return $active;
    }

    /**
     * Zapasowo: żywy symlinks/<hash> (zamówienia sprzed P5 bez wpisów wersji w bazie).
     */
    private function hasActiveSymlink(string $hash): bool
    {
        $symlink = $this->dataDir . '/symlinks/' . $hash;
        if (!is_dir($symlink)) {
            return false;
        }
        // is_dir() podąża za symlinkiem i zwraca true tylko gdy target istnieje
        return true;
    }

    private function removeDir(string $dir): bool
    {
        // Rekurencyjne usuwanie katalogu
        $files = glob($dir . '/{,.}*', GLOB_BRACE) ?: [];
        foreach ($files as $file) {
            if (basename($file) === '.' || basename($file) === '..') {
                continue;
            }
            if (is_dir($file)) {
                $this->removeDir($file);
            } else {
                unlink($file);
            }
        }
        return rmdir($dir);
    }
}
