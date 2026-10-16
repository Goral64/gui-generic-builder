<?php
/**
 * GUI-Generic Builder
 * ClearErrorsCommand.php — usuwa katalogi z nieudaną kompilacją (status „error” w bazie albo dawny error.log)
 * Odpowiednik skryptu clearErrors.sh z integracją bazy danych.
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
use function array_keys;
use function basename;
use function file_exists;
use function glob;
use function is_dir;
use function is_link;
use function symlink;
use function unlink;

#[AsCommand(
    name: 'app:maintenance:clear-errors',
    description: 'Usuwa katalogi z nieudaną kompilacją (error.log), naprawia/usuwa symlinki i aktualizuje bazę danych',
)]
class ClearErrorsCommand extends Command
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

        $io->title('Czyszczenie katalogów z błędami kompilacji');
        if ($dryRun) {
            $io->note('Tryb testowy (dry-run) — brak zmian na dysku i w bazie');
        }

        // Wzorce katalogów z error.log (głębokość 3 i 4 — lang/hash i board/lang/hash) — kompilacje sprzed P3
        $patterns = [
            $this->dataDir . '/bv*/gv*/*/*/error.log',
            $this->dataDir . '/bv*/gv*/*/*/*/error.log',
            $this->dataDir . '/test/bv*/gv*/*/*/error.log',
            $this->dataDir . '/test/bv*/gv*/*/*/*/error.log',
        ];

        $errorLogs = [];
        foreach ($patterns as $pattern) {
            $errorLogs = array_merge($errorLogs, glob($pattern) ?: []);
        }
        $dirs = [];
        foreach ($errorLogs as $errorLog) {
            $dirs[dirname($errorLog)] = true;
        }
        // Od P3 error.log nie zostaje po kompilacji (dane w bazie) — katalogi nieudanych kompilacji wg statusu w bazie
        foreach ($this->versionRepository->findAllWithStatus('error') as $errorVersion) {
            $dir = $this->dataDir . '/' . $errorVersion->getPath();
            if ($errorVersion->getPath() !== '' && is_dir($dir)) {
                $dirs[$dir] = true;
            }
        }

        $removed = 0;
        $dbUpdated = 0;
        $errors = 0;

        foreach (array_keys($dirs) as $dir) {
            $hash = basename($dir);

            if (strlen($hash) !== 32) {
                continue;
            }

            // Pomiń ścieżki prowadzące przez samoreferencyjne symlinki
            if (is_link($dir)) {
                continue;
            }

            $io->text("Błąd kompilacji: $dir");

            $relPath = $this->toRelativePath($dir);

            // Ustaw status error w bazie (master + wersja) przed usunięciem
            $entity = $this->firmwareBuildRepository->findByHash($hash);
            if ($entity !== null) {
                if (!$dryRun) {
                    $entity->setStatus('error');
                    $this->firmwareBuildRepository->save($entity);
                }
                $dbUpdated++;
            }
            $version = $this->versionRepository->findByPath($relPath);
            if ($version !== null && !$dryRun) {
                $version->setStatus('error');
                $this->versionRepository->save($version);
            }

            if (!$dryRun) {
                // Dawne zamówienia mają symlinks/<hash> (od P5 skrypt kompilacji ich nie tworzy) — usuwany i odtwarzany
                // na zastępczy katalog; zamówienie w bazie poprawiane także bez symlinka, gdy wskazywało ten katalog
                $symlink = $this->dataDir . '/symlinks/' . $hash;
                $hadSymlink = is_link($symlink);
                if ($hadSymlink) {
                    unlink($symlink);
                    $io->text("  Usunięto symlink: $symlink");
                }
                $pointsHere = $entity !== null && $entity->getHashUrl() === $relPath;

                if ($hadSymlink || $pointsHere) {
                    // Spróbuj znaleźć nowszy poprawny katalog z tym samym hashem
                    $replacement = $this->findNewestValidDir($hash);
                    if ($replacement !== null) {
                        if ($hadSymlink) {
                            symlink($replacement, $symlink);
                            $io->text("  Odtworzono symlink → $replacement");
                        }
                        if ($entity !== null) {
                            $replacementRelPath = $this->toRelativePath($replacement);
                            $entity->setHashUrl($replacementRelPath)->setStatus('ready');
                            $this->firmwareBuildRepository->save($entity);
                        }
                        // Ustaw status ready dla wersji zastępczej
                        $replacementVersion = $this->versionRepository->findByPath($this->toRelativePath($replacement));
                        if ($replacementVersion !== null) {
                            $replacementVersion->setStatus('ready');
                            $this->versionRepository->save($replacementVersion);
                        }
                    } elseif ($entity !== null) {
                        // Brak zastępcy — wyczyść hash_url
                        $oldHashUrl = $entity->getHashUrl();
                        $entity->setHashUrl('')->setStatus('outdated');
                        $this->firmwareBuildRepository->save($entity);
                        // Oznacz poprzednią wersję jako outdated — ale nie tę, która właśnie zakończyła się błędem:
                        // status „error” jest potrzebny app:build:notify-errors, a czyszczenie może je wyprzedzić
                        $oldVersion = $this->versionRepository->findByPath($oldHashUrl);
                        if ($oldVersion !== null && $oldHashUrl !== $relPath) {
                            $oldVersion->setStatus('outdated');
                            $this->versionRepository->save($oldVersion);
                        }
                    }
                }

                if (!$this->removeDir($dir)) {
                    $io->warning("Nie udało się usunąć katalogu: $dir");
                    $errors++;
                    continue;
                }
            }
            $removed++;
        }

        $io->success("Usunięto katalogów z błędami: $removed | zaktualizowano w DB: $dbUpdated | błędów: $errors");

        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Szuka nowszego katalogu z tym samym hashem (bez error.log, z plikiem binarnym).
     */
    private function findNewestValidDir(string $hash): ?string
    {
        $patterns = [
            $this->dataDir . '/bv*/gv*/*/' . $hash,
            $this->dataDir . '/bv*/gv*/*/*/' . $hash,
            $this->dataDir . '/test/bv*/gv*/*/' . $hash,
            $this->dataDir . '/test/bv*/gv*/*/*/' . $hash,
        ];

        $candidates = [];
        foreach ($patterns as $pattern) {
            foreach (glob($pattern) ?: [] as $dir) {
                if (is_dir($dir)
                    && !file_exists($dir . '/error.log')
                    && file_exists($dir . '/GUI-Generic.ino.bin')
                ) {
                    $candidates[] = $dir;
                }
            }
        }

        if (empty($candidates)) {
            return null;
        }

        // Najnowszy według czasu modyfikacji
        usort($candidates, static fn($a, $b) => filemtime($b) <=> filemtime($a));

        return $candidates[0];
    }

    private function toRelativePath(string $absolutePath): string
    {
        $prefix = $this->dataDir . '/';
        return str_starts_with($absolutePath, $prefix)
            ? substr($absolutePath, strlen($prefix))
            : $absolutePath;
    }

    private function removeDir(string $dir): bool
    {
        $files = glob($dir . '/{,.}*', GLOB_BRACE) ?: [];
        foreach ($files as $file) {
            if (basename($file) === '.' || basename($file) === '..') {
                continue;
            }
            if (is_link($file)) {
                // Symlink usuwamy bez podążania za nim (is_dir() podąża za symlinkami)
                unlink($file);
            } elseif (is_dir($file)) {
                $this->removeDir($file);
            } else {
                unlink($file);
            }
        }
        return rmdir($dir);
    }
}
