<?php
/**
 * GUI-Generic Builder
 * BuildSetStatusCommand.php — aktualizuje status kompilacji w bazie danych
 * Wywoływana przez gui-generic-builder.sh po zakończeniu kompilacji.
 * Z opcją --all przeleci wszystkie wpisy w tabeli i zaktualizuje statusy.
 * @author Goral64
 */

namespace App\Command;

use App\Entity\CompileRun;
use App\Entity\FirmwareBuild;
use App\Repository\CompileRunRepository;
use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Service\BuildDataReader;
use App\Service\ErrorSignatureService;
use App\Service\TransientBuildErrors;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function file_exists;
use function in_array;
use function is_file;
use function unlink;

#[AsCommand(
    name: 'app:build:set-status',
    description: 'Aktualizuje status kompilacji w bazie danych na podstawie stanu systemu plików',
)]
class BuildSetStatusCommand extends Command
{
    public function __construct(
        private readonly FirmwareBuildRepository $firmwareBuildRepository,
        private readonly CompileRunRepository $compileRuns,
        private readonly FirmwareBuildVersionRepository $versions,
        private readonly BuildDataReader $buildData,
        private readonly ErrorSignatureService $signatures,
        private readonly TransientBuildErrors $transient,
        #[Autowire('%env(DATA_DIR)%')] private readonly string $dataDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('hash', InputArgument::OPTIONAL, 'Hash (MD5) kompilacji firmware');
        $this->addOption('all', null, InputOption::VALUE_NONE, 'Zaktualizuj statusy wszystkich wpisów w bazie');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Tryb testowy — pokaż co by się zmieniło bez zapisu');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        if ($input->getOption('all')) {
            return $this->syncAll($io, $dryRun);
        }

        $hash = (string) $input->getArgument('hash');
        if ($hash === '') {
            $io->error('Podaj hash lub użyj opcji --all');
            return Command::FAILURE;
        }

        return $this->syncOne($io, $hash, $dryRun);
    }

    private function syncOne(SymfonyStyle $io, string $hash, bool $dryRun): int
    {
        $entity = $this->firmwareBuildRepository->findByHash($hash);
        if ($entity === null) {
            $io->warning("Kompilacja $hash nie istnieje w bazie danych — pomijam");
            // Wpis historii i tak trzeba zamknąć (wynik nieznany), chyba że zadanie jest jeszcze w kolejce
            if (!$dryRun && (glob($this->dataDir . '/*_' . $hash . '.sh*') ?: []) === []) {
                $this->closeRun($io, $hash, 'outdated', null);
            }
            return Command::SUCCESS;
        }

        $oldStatus = $entity->getStatus();
        $newStatus = $this->detectStatus($hash, $entity->getHashUrl());

        // Log czytany teraz, tuż po kompilacji — po zapisie w bazie plik jest usuwany (updateVersion())
        $errorLog = $newStatus === 'error' ? $this->buildData->forBuild($hash, $entity->getHashUrl()) : null;
        $signature = $errorLog !== null ? $this->signatures->computeSignature($errorLog) : null;

        if (!$dryRun) {
            $this->closeRun($io, $hash, $newStatus, $signature);
            if ($newStatus === 'error' && TransientBuildErrors::isTransient($errorLog)) {
                // Błąd infrastruktury, nie kodu — wersja usuwana, następne zamówienie skompiluje ją od nowa
                $version = $this->versions->findByPath($entity->getHashUrl());
                if ($version !== null) {
                    $this->transient->discard($version);
                }
                $newStatus = $this->detectStatus($hash, $entity->getHashUrl());
                $io->text("Wersja {$entity->getHashUrl()}: błąd przejściowy (katalog kompilacji zniknął) — wersja usunięta, do ponownej kompilacji");
            } else {
                $this->updateVersion($io, $entity->getHashUrl(), $newStatus, $errorLog, $signature);
            }
        }

        if ($oldStatus === $newStatus) {
            $io->text("$hash — status bez zmian: $oldStatus");
            return Command::SUCCESS;
        }

        if (!$dryRun) {
            $entity->setStatus($newStatus);
            $this->firmwareBuildRepository->save($entity);
        }

        $io->success("$hash: $oldStatus → $newStatus" . ($dryRun ? ' (dry-run)' : ''));
        return Command::SUCCESS;
    }

    private function syncAll(SymfonyStyle $io, bool $dryRun): int
    {
        $io->title('Synchronizacja statusów wszystkich kompilacji');
        if ($dryRun) {
            $io->note('Tryb testowy (dry-run) — brak zmian w bazie');
        }

        $entities = $this->firmwareBuildRepository->findAll();
        $total = count($entities);
        $io->text("Znaleziono wpisów: $total");

        $counts = ['bez zmian' => 0, 'zaktualizowano' => 0];
        $progressBar = $io->createProgressBar($total);
        $progressBar->start();

        $batch = 0;
        foreach ($entities as $entity) {
            $hash      = $entity->getHash();
            $oldStatus = $entity->getStatus();
            $newStatus = $this->detectStatus($hash, $entity->getHashUrl());

            if ($oldStatus !== $newStatus) {
                if (!$dryRun) {
                    $entity->setStatus($newStatus);
                    // Flush co 200 rekordów — nie ładujemy wszystkiego naraz
                    if (++$batch % 200 === 0) {
                        $this->firmwareBuildRepository->flush();
                    }
                }
                $counts['zaktualizowano']++;
                $io->writeln(''); // nowa linia dla czytelności paska
                $io->text("  $hash: $oldStatus → $newStatus");
            } else {
                $counts['bez zmian']++;
            }

            $progressBar->advance();
        }

        if (!$dryRun && $batch % 200 !== 0) {
            $this->firmwareBuildRepository->flush();
        }

        $progressBar->finish();
        $io->newLine(2);
        $io->success(sprintf(
            'Gotowe%s — zaktualizowano: %d | bez zmian: %d | łącznie: %d',
            $dryRun ? ' (dry-run)' : '',
            $counts['zaktualizowano'],
            $counts['bez zmian'],
            $total,
        ));

        return Command::SUCCESS;
    }

    /**
     * Zamyka otwarty przebieg w historii kompilacji wynikiem wynikającym ze stanu plików.
     */
    private function closeRun(SymfonyStyle $io, string $hash, string $status, ?string $signature): void
    {
        $run = $this->compileRuns->findRunning($hash);
        // Zadanie .sh.run zostało (kompilacja przerwana, np. restart kontenera) — przebieg zamknie app:build:interrupted,
        // który liczy przerwania do limitu ponowień
        if ($run === null || $status === 'building') {
            return;
        }

        $result = match ($status) {
            'ready' => CompileRun::RESULT_OK,
            'error' => CompileRun::RESULT_ERROR,
            default => CompileRun::RESULT_UNKNOWN,
        };
        $run->finish($result, $result === CompileRun::RESULT_ERROR ? $signature : null);
        $this->compileRuns->save($run);

        $io->text("$hash — przebieg zamknięty: {$result} ({$run->getDurationSeconds()}s)");
    }

    /**
     * Status wersji firmware po kompilacji oraz dane kompilacji w bazie: skrypt (cmd.sh), wyjście (status.log),
     * a przy błędzie pełny log i sygnatura — na nich opiera się app:build:notify-errors.
     * Po udanym zapisie pliki danych są usuwane z katalogu wersji — na dysku zostają tylko pliki firmware.
     */
    private function updateVersion(SymfonyStyle $io, string $hashUrl, string $status, ?string $errorLog, ?string $signature): void
    {
        if ($hashUrl === '' || !in_array($status, ['ready', 'error'], true)) {
            return;
        }
        $version = $this->versions->findByPath($hashUrl);
        if ($version === null) {
            return;
        }

        $version->setStatus($status)
            ->setBuildScript($this->buildData->forPath($hashUrl, BuildDataReader::BUILD_SCRIPT))
            ->setStatusLog($this->buildData->forPath($hashUrl, BuildDataReader::STATUS_LOG));
        if ($status === 'error') {
            $version->setErrorLog($errorLog)->setErrorSignature($signature);
        }
        $this->versions->save($version);
        $removed = $this->removeDataFiles($hashUrl);

        $io->text("Wersja $hashUrl: $status" . ($status === 'error' && $errorLog === null ? ' (brak error.log)' : '')
            . ($removed > 0 ? " — pliki danych w bazie, usunięte z dysku: $removed" : ''));
    }

    /**
     * Usuwa pliki danych kompilacji (cmd.sh, status.log, error.log) z katalogu wersji.
     * Wywoływane dopiero po zapisie w bazie — wyjątek zapisu przerywa komendę przed usunięciem.
     */
    private function removeDataFiles(string $hashUrl): int
    {
        $removed = 0;
        foreach (BuildDataReader::DATA_FILES as $file) {
            $path = $this->dataDir . '/' . $hashUrl . '/' . $file;
            if (is_file($path) && unlink($path)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Wykrywa status kompilacji na podstawie stanu systemu plików.
     * Kolejność sprawdzania: error → ready → building → wait → outdated
     */
    private function detectStatus(string $hash, string $hashUrl): string
    {
        // Katalog wersji zamówienia (hash_url); symlink tylko dla dawnych zamówień bez hash_url —
        // skrypt kompilacji nie tworzy symlinków, więc stary symlink wskazywałby poprzednią kompilację
        $symlinksDir = $hashUrl === '' ? $this->dataDir . '/symlinks/' . $hash : null;

        // Błąd kompilacji — error.log w katalogu docelowym lub przez symlink
        if ($symlinksDir !== null && file_exists($symlinksDir . '/error.log')) {
            return 'error';
        }
        if ($hashUrl !== '' && file_exists($this->dataDir . '/' . $hashUrl . '/error.log')) {
            return 'error';
        }
        // Plik error.log nie zostaje po kompilacji — wynik jest w bazie
        if ($hashUrl !== '' && $this->versions->findByPath($hashUrl)?->getStatus() === 'error') {
            return 'error';
        }

        // Sukces — plik binarny dostępny przez symlink lub bezpośrednio
        if ($symlinksDir !== null && file_exists($symlinksDir . '/GUI-Generic.ino.bin')) {
            return 'ready';
        }
        if ($hashUrl !== '' && file_exists($this->dataDir . '/' . $hashUrl . '/GUI-Generic.ino.bin')) {
            return 'ready';
        }

        // Trwa kompilacja — plik .sh.run istnieje
        if ($this->shFileExists($hashUrl, '.sh.run')) {
            return 'building';
        }

        // W kolejce — plik .sh istnieje
        if ($this->shFileExists($hashUrl, '.sh')) {
            return 'wait';
        }

        // Pliki usunięte przez skrypt porządkujący
        return 'outdated';
    }

    private function shFileExists(string $hashUrl, string $suffix): bool
    {
        if ($hashUrl === '') {
            return false;
        }
        $shName = str_replace('/', '_', $hashUrl) . $suffix;
        return file_exists($this->dataDir . '/' . $shName);
    }
}