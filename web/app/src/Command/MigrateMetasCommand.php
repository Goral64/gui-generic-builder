<?php
/**
 * GUI-Generic Builder
 * MigrateMetasCommand.php — pełna synchronizacja danych z plików app_data do bazy
 * Uzupełnia braki, niczego nie nadpisuje (poza --force dla nowych wierszy): zamówienia z metas/,
 * wersje z katalogów bv…/gv…/<język>/<hash> razem z danymi kompilacji (cmd.sh, status.log, error.log),
 * wersje źródeł, stan aplikacji (app_state) i liczniki. Na końcu raport braków. Używa DBAL — wydajne przy dziesiątkach tysięcy plików.
 * @author Goral64
 */

namespace App\Command;

use App\DataSync\VersionDirectory;
use App\Monitoring\CompileQueue;
use App\Repository\CounterRepository;
use App\Repository\SourceVersionRepository;
use App\Service\BuildDataReader;
use App\Service\ErrorSignatureService;
use App\State\SourceVersionStore;
use App\State\StateStore;
use arduino_cli\Build;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function array_diff_key;
use function array_fill;
use function array_keys;
use function array_pad;
use function basename;
use function count;
use function date;
use function explode;
use function file_exists;
use function file_get_contents;
use function filemtime;
use function glob;
use function implode;
use function in_array;
use function is_numeric;
use function is_scalar;
use function is_dir;
use function json_decode;
use function json_encode;
use function ltrim;
use function microtime;
use function max;
use function round;
use function sprintf;
use function strlen;
use function substr;
use function time;
use function unserialize;

#[AsCommand(
    name: 'app:migration:migrate-metas',
    description: 'Pełna synchronizacja plików app_data do bazy (zamówienia, wersje z danymi kompilacji, wersje źródeł, liczniki)',
)]
class MigrateMetasCommand extends Command
{
    private const DEFAULT_BATCH_SIZE = 500;

    /** Górna granica wielkości jednego INSERT-a — logi kompilacji potrafią mieć megabajty */
    private const MAX_BATCH_BYTES = 4 * 1024 * 1024;

    /** Liczba przykładów pokazywanych w raporcie dla każdej pozycji */
    private const EXAMPLES = 5;

    /** @var list<array{string, string, int}> */
    private array $report = [];

    /** @var array<string, list<string>> */
    private array $examples = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly CounterRepository $counterRepository,
        private readonly BuildDataReader $buildData,
        private readonly ErrorSignatureService $signatures,
        private readonly CompileQueue $queue,
        private readonly SourceVersionStore $sourceVersionStore,
        private readonly SourceVersionRepository $sourceVersions,
        private readonly StateStore $state,
        #[Autowire('%env(DATA_DIR)%')] private readonly string $dataDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Tylko raport — bez zapisu do bazy')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Nadpisuj istniejące zamówienia i wersje danymi z plików (ON DUPLICATE KEY UPDATE)')
            ->addOption('batch-size', null, InputOption::VALUE_REQUIRED, 'Liczba rekordów na jeden INSERT', self::DEFAULT_BATCH_SIZE)
            ->addOption('skip-versions', null, InputOption::VALUE_NONE, 'Pomiń wersje (katalogi bv…/gv…)')
            ->addOption('skip-serialized', null, InputOption::VALUE_NONE, 'Nie zapisuj serialized_build (szybsze, pliki metas/ muszą pozostać)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun         = (bool) $input->getOption('dry-run');
        $force          = (bool) $input->getOption('force');
        $batchSize      = max(1, self::toInt($input->getOption('batch-size')));
        $skipSerialized = (bool) $input->getOption('skip-serialized');
        $skipVersions   = (bool) $input->getOption('skip-versions');

        $io->title('Pełna synchronizacja pliki → baza');
        if ($dryRun) {
            $io->note('Tryb testowy (dry-run) — tylko raport, bez zapisu do bazy');
        }
        if ($skipSerialized) {
            $io->note('Tryb --skip-serialized: pliki metas/ muszą pozostać jako fallback');
        }

        $startTime = microtime(true);
        $errors = $this->syncBuilds($io, $dryRun, $force, $batchSize, $skipSerialized);
        if (!$skipVersions) {
            $this->syncVersions($io, $dryRun, $force, $batchSize);
        }
        $this->syncSourceVersions($io, $dryRun);
        $this->migrateCounters($io, $dryRun);
        $this->syncStates($io, $dryRun);

        $this->printReport($io, $dryRun, round(microtime(true) - $startTime, 1));

        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Zamówienia z metas/ → firmware_builds: nowe wiersze oraz uzupełnienie pustego serialized_build.
     * Zwraca liczbę plików, których nie udało się odczytać.
     */
    private function syncBuilds(SymfonyStyle $io, bool $dryRun, bool $force, int $batchSize, bool $skipSerialized): int
    {
        $area = 'Zamówienia (metas/)';
        $metaDir = $this->dataDir . '/metas';
        if (!is_dir($metaDir)) {
            $io->warning("Katalog metas/ nie istnieje: $metaDir");
            return 0;
        }

        $files = glob($metaDir . '/*') ?: [];
        $io->section(sprintf('%s: %d plików', $area, count($files)));

        /** @var array<string, bool> $existing hash => czy serialized_build jest pusty */
        $existing = [];
        $rows = $this->connection->fetchAllKeyValue(
            "SELECT hash, (serialized_build IS NULL OR serialized_build = '') FROM firmware_builds",
        );
        foreach ($rows as $hash => $empty) {
            $existing[(string) $hash] = self::toInt($empty) === 1;
        }

        $inserted = 0;
        $filled = 0;
        $skipped = 0;
        $errors = 0;
        $batch = [];

        foreach ($io->progressIterate($files) as $file) {
            $hash = basename($file);
            $known = isset($existing[$hash]);

            if ($known && !$force) {
                if ($skipSerialized || !$existing[$hash]) {
                    $skipped++;
                    continue;
                }
                $serialized = (string) file_get_contents($file);
                if (!$this->unserializeBuild($serialized) instanceof Build) {
                    $errors++;
                    $this->example($area . ': nieczytelne pliki', $hash);
                    continue;
                }
                if (!$dryRun) {
                    $this->connection->executeStatement(
                        "UPDATE firmware_builds SET serialized_build = ? WHERE hash = ? AND (serialized_build IS NULL OR serialized_build = '')",
                        [$serialized, $hash],
                    );
                }
                $filled++;
                $this->example($area . ': uzupełniony serialized_build', $hash);
                continue;
            }

            $serialized = (string) file_get_contents($file);
            $build = $this->unserializeBuild($serialized);
            if (!$build instanceof Build) {
                $errors++;
                $this->example($area . ': nieczytelne pliki', $hash);
                continue;
            }

            $batch[] = $this->buildRow($hash, $build, $skipSerialized ? '' : $serialized, $file);
            if (!$known) {
                $inserted++;
                $this->example($area . ': nowe w bazie', $hash);
            }

            if (count($batch) >= $batchSize) {
                $dryRun || $this->bulkInsert('firmware_builds', $batch, $force, ['hash']);
                $batch = [];
            }
        }
        if ($batch !== [] && !$dryRun) {
            $this->bulkInsert('firmware_builds', $batch, $force, ['hash']);
        }

        $this->count($area, 'plików', count($files));
        $this->count($area, 'nowe w bazie', $inserted);
        $this->count($area, 'uzupełniony serialized_build', $filled);
        $this->count($area, 'bez zmian (już w bazie)', $skipped);
        $this->count($area, 'nieczytelne pliki', $errors);
        $metaHashes = [];
        foreach ($files as $file) {
            $metaHashes[basename($file)] = true;
        }
        $this->count($area, 'w bazie bez pliku metas/', count(array_diff_key($existing, $metaHashes)));

        return $errors;
    }

    /**
     * Wiersz firmware_builds z odczytanego zamówienia.
     *
     * @return array<string, int|string>
     */
    private function buildRow(string $hash, Build $build, string $serialized, string $file): array
    {
        $optionsHash = $build->getOptionsHash();
        [$bv, $gv, $lang, $test] = $this->parseOptionsHash($optionsHash);

        // hash_url wypełniony tylko gdy pliki firmware fizycznie istnieją
        // is_dir() podąża za symlinkiem — zwraca false dla zerwanego symlinka
        $filesExist = is_dir($this->dataDir . '/' . $optionsHash)
            || is_dir($this->dataDir . '/symlinks/' . $hash);
        $time = filemtime($file);

        return [
            'hash'             => $hash,
            'hash_url'         => $filesExist ? substr($optionsHash, 0, 100) : '',
            'builder_ver'      => substr(ltrim($bv, 'bv'), 0, 20),
            'gui_ver'          => substr(ltrim($gv, 'gv'), 0, 20),
            'lang'             => substr($lang, 0, 10),
            'mode'             => substr($build->getMode(), 0, 20),
            'board'            => substr($build->getBoard(), 0, 100),
            'board_model'      => substr($build->getBoardModel(), 0, 100),
            'board_name'       => substr($build->getBoardName(), 0, 150),
            'board_version'    => substr($build->getBoardVersion(), 0, 20),
            'json_board'       => substr($build->getJsonBoard(), 0, 50),
            'json_definition'  => $build->getJsonDefinition(),
            'flash_size'       => substr($build->getFlashSize(), 0, 64),
            'fcpu'             => substr($build->getFCPU(), 0, 20),
            'flags'            => '',
            'config_option'    => '',
            'test_mode'        => (int) (bool) $test,
            'options'          => (string) json_encode($build->getOptions()),
            'serialized_build' => $serialized,
            // Data zamówienia z pliku — „teraz” zafałszowałoby historię
            'created_at'       => date('Y-m-d H:i:s', $time === false ? time() : $time),
        ];
    }

    /**
     * Wersje z katalogów → firmware_build_versions. Nowe wiersze dostają dane kompilacji z plików; w istniejących
     * uzupełniane są tylko puste kolumny, a status „wait” bez zlecenia w kolejce zastępuje wynik z plików.
     * Wersje, które są w kolejce, są pomijane — ich dane zapisze app:build:set-status.
     */
    private function syncVersions(SymfonyStyle $io, bool $dryRun, bool $force, int $batchSize): void
    {
        $area = 'Wersje (katalogi)';
        $rejected = [];
        $dirs = VersionDirectory::scan($this->dataDir, $rejected);
        foreach ($rejected as $path) {
            $this->example($area . ': nietypowa ścieżka — pominięte', $path);
        }
        $io->section(sprintf('%s: %d katalogów', $area, count($dirs)));

        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, path, status, build_script IS NULL AS no_script, status_log IS NULL AS no_output,
                    error_log IS NULL AS no_error_log, error_signature IS NULL AS no_signature
             FROM firmware_build_versions',
        );
        /** @var array<string, array{id: int, status: string, noScript: bool, noOutput: bool, noErrorLog: bool, noSignature: bool}> $existing */
        $existing = [];
        foreach ($rows as $row) {
            $existing[self::toString($row['path'])] = [
                'id'          => self::toInt($row['id']),
                'status'      => self::toString($row['status']),
                'noScript'    => self::toInt($row['no_script']) === 1,
                'noOutput'    => self::toInt($row['no_output']) === 1,
                'noErrorLog'  => self::toInt($row['no_error_log']) === 1,
                'noSignature' => self::toInt($row['no_signature']) === 1,
            ];
        }
        $knownHashes = [];
        foreach ($this->connection->fetchFirstColumn('SELECT hash FROM firmware_builds') as $hash) {
            $knownHashes[self::toString($hash)] = true;
        }

        $counts = [
            'nowe: gotowe' => 0, 'nowe: błąd' => 0, 'nowe: usunięte pliki firmware' => 0,
            'uzupełniony skrypt (cmd.sh)' => 0, 'uzupełnione wyjście (status.log)' => 0,
            'uzupełniony log błędu (error.log)' => 0, 'naprawiony zawieszony „wait”' => 0,
            'w kolejce — pominięte' => 0, 'bez zamówienia w bazie — pominięte' => 0, 'bez zmian' => 0,
        ];
        $seen = [];
        $batch = [];
        $batchBytes = 0;

        foreach ($io->progressIterate($dirs) as $dir) {
            $seen[$dir->path] = true;
            if ($this->queue->stateForPath($dir->path) !== null) {
                $counts['w kolejce — pominięte']++;
                continue;
            }

            $status = $dir->status($this->dataDir);
            $script = $this->buildData->forPath($dir->path, BuildDataReader::BUILD_SCRIPT);
            $output = $this->buildData->forPath($dir->path, BuildDataReader::STATUS_LOG);
            $errorLog = $this->buildData->forPath($dir->path, BuildDataReader::ERROR_LOG);
            $row = $existing[$dir->path] ?? null;

            if ($row === null || $force) {
                if (!isset($knownHashes[$dir->hash])) {
                    $counts['bez zamówienia w bazie — pominięte']++;
                    $this->example($area . ': bez zamówienia w bazie — pominięte', $dir->path);
                    continue;
                }
                $batch[] = [
                    'hash'            => $dir->hash,
                    'builder_ver'     => $dir->builderVer,
                    'gui_ver'         => $dir->guiVer,
                    'lang'            => $dir->lang,
                    'test_mode'       => (int) $dir->testMode,
                    'path'            => $dir->path,
                    'status'          => $status,
                    'build_script'    => $script,
                    'status_log'      => $output,
                    'error_log'       => $errorLog,
                    'error_signature' => $errorLog !== null ? $this->signatures->computeSignature($errorLog) : null,
                    'created_at'      => date('Y-m-d H:i:s', $dir->createdAt($this->dataDir) ?: time()),
                ];
                $batchBytes += strlen((string) $script) + strlen((string) $output) + strlen((string) $errorLog);
                if ($row === null) {
                    $key = match ($status) {
                        VersionDirectory::STATUS_READY => 'nowe: gotowe',
                        VersionDirectory::STATUS_ERROR => 'nowe: błąd',
                        default => 'nowe: usunięte pliki firmware',
                    };
                    $counts[$key]++;
                    $this->example($area . ': ' . $key, $dir->path);
                }
                if (count($batch) >= $batchSize || $batchBytes >= self::MAX_BATCH_BYTES) {
                    $dryRun || $this->bulkInsert('firmware_build_versions', $batch, $force, ['hash', 'builder_ver', 'gui_ver', 'lang', 'test_mode', 'path']);
                    $batch = [];
                    $batchBytes = 0;
                }
                continue;
            }

            // Istniejąca wersja — tylko puste kolumny i zawieszony status
            $set = [];
            $params = [];
            if ($row['noScript'] && $script !== null) {
                $set[] = 'build_script = COALESCE(build_script, ?)';
                $params[] = $script;
                $counts['uzupełniony skrypt (cmd.sh)']++;
            }
            if ($row['noOutput'] && $output !== null) {
                $set[] = 'status_log = COALESCE(status_log, ?)';
                $params[] = $output;
                $counts['uzupełnione wyjście (status.log)']++;
            }
            if ($row['noErrorLog'] && $errorLog !== null) {
                $set[] = 'error_log = COALESCE(error_log, ?)';
                $params[] = $errorLog;
                $counts['uzupełniony log błędu (error.log)']++;
                $this->example($area . ': uzupełniony log błędu (error.log)', $dir->path);
                if ($row['noSignature']) {
                    $set[] = 'error_signature = COALESCE(error_signature, ?)';
                    $params[] = $this->signatures->computeSignature($errorLog);
                }
            }
            if ($row['status'] === 'wait') {
                // Warunek w SQL chroni przed wyścigiem z właśnie zakończoną kompilacją
                $set[] = "status = IF(status = 'wait', ?, status)";
                $params[] = $status;
                $counts['naprawiony zawieszony „wait”']++;
                $this->example($area . ': naprawiony zawieszony „wait”', $dir->path . ' → ' . $status);
            }
            if ($set === []) {
                $counts['bez zmian']++;
                continue;
            }
            if (!$dryRun) {
                $params[] = $row['id'];
                $this->connection->executeStatement(
                    'UPDATE firmware_build_versions SET ' . implode(', ', $set) . ' WHERE id = ?',
                    $params,
                );
            }
        }
        if ($batch !== [] && !$dryRun) {
            $this->bulkInsert('firmware_build_versions', $batch, $force, ['hash', 'builder_ver', 'gui_ver', 'lang', 'test_mode', 'path']);
        }

        $this->count($area, 'katalogów', count($dirs));
        $this->count($area, 'nietypowa ścieżka — pominięte', count($rejected));
        foreach ($counts as $label => $value) {
            $this->count($area, $label, $value);
        }

        // Wpisy w bazie, dla których nie ma już katalogu — tylko raport (porządkowanie to osobna decyzja)
        $missingDir = ['ready' => 0, 'error' => 0, 'wait' => 0];
        foreach ($existing as $path => $row) {
            $rowStatus = $row['status'];
            if (!isset($seen[$path]) && isset($missingDir[$rowStatus]) && $this->queue->stateForPath($path) === null) {
                $missingDir[$rowStatus]++;
                $this->example($area . ": w bazie „{$rowStatus}”, brak katalogu", $path);
            }
        }
        foreach ($missingDir as $rowStatus => $value) {
            $this->count($area, "w bazie „{$rowStatus}”, brak katalogu", $value);
        }
    }

    /**
     * Wersje źródeł z dawnych plików (guiVer, builderVer…) → source_versions, tylko gdy w bazie ich brak.
     * Różnica wersji jest wyłącznie informacją: od P2 aktualna jest baza, a pliki się nie zmieniają.
     */
    private function syncSourceVersions(SymfonyStyle $io, bool $dryRun): void
    {
        $area = 'Wersje źródeł';
        $io->section($area);

        $files = [];
        foreach (SourceVersionStore::INSTANCES as $instance) {
            $version = $this->sourceVersionStore->fromFile($instance);
            if ($version !== null) {
                $files[$instance] = $version;
            }
        }
        $database = $this->sourceVersions->all();
        $missing = 0;
        $different = 0;
        foreach ($files as $instance => $version) {
            if (!isset($database[$instance])) {
                $missing++;
                $this->example($area . ': przeniesione do bazy', "$instance = $version");
                if (!$dryRun) {
                    $this->sourceVersionStore->set($instance, $version);
                }
            } elseif ($database[$instance] !== $version) {
                $different++;
                $this->example($area . ': plik starszy niż baza (bez zmian)', "$instance: plik $version, baza {$database[$instance]}");
            }
        }

        $this->count($area, 'plików', count($files));
        $this->count($area, 'przeniesione do bazy', $missing);
        $this->count($area, 'plik starszy niż baza (bez zmian)', $different);
    }

    private function migrateCounters(SymfonyStyle $io, bool $dryRun): void
    {
        $area = 'Liczniki (dawne pliki)';
        $io->section($area);
        foreach (['generated', 'downloaded', 'installed'] as $name) {
            $file = $this->dataDir . '/' . $name;
            if (!file_exists($file)) {
                continue;
            }
            $value = self::toInt(@json_decode((string) file_get_contents($file)));
            $current = $this->counterRepository->getValue($name);
            $this->count($area, "$name (plik $value, baza $current) — do podniesienia w bazie", $value > $current ? 1 : 0);
            if (!$dryRun && $value > $current) {
                $this->counterRepository->syncValue($name, $value);
            }
        }
    }

    /**
     * Stan aplikacji z dawnych plików (katalog Arduino, synchronizacja źródeł, stan usług) → app_state,
     * tylko gdy w bazie jeszcze go nie ma. Nowsze dane zapisuje już scheduler.
     */
    private function syncStates(SymfonyStyle $io, bool $dryRun): void
    {
        $area = 'Stan aplikacji (app_state)';
        $io->section($area);
        foreach (StateStore::LEGACY_FILES as $name => $file) {
            $data = $this->state->fromLegacyFile($name);
            if ($data === null) {
                $this->count($area, "$file: brak pliku", 1);
                continue;
            }
            if ($this->state->fromDatabase($name) !== null) {
                $this->count($area, "$file: już w bazie", 1);
                continue;
            }
            if (!$dryRun) {
                $this->state->put($name, $data);
            }
            $this->count($area, "$file: przeniesiony do bazy", 1);
        }
    }

    private function printReport(SymfonyStyle $io, bool $dryRun, float $elapsed): void
    {
        $io->section('Raport' . ($dryRun ? ' (dry-run — nic nie zapisano)' : ''));
        $io->table(['Obszar', 'Pozycja', 'Liczba'], $this->report);

        foreach ($this->examples as $label => $items) {
            $io->text("<info>$label</info> (przykłady):");
            $io->listing($items);
        }
        $io->success(sprintf('Gotowe%s | czas: %ss', $dryRun ? ' (dry-run)' : '', $elapsed));
    }

    private function count(string $area, string $label, int $value): void
    {
        $this->report[] = [$area, $label, $value];
    }

    private function example(string $label, string $item): void
    {
        if (count($this->examples[$label] ?? []) < self::EXAMPLES) {
            $this->examples[$label][] = $item;
        }
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function toString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function unserializeBuild(string $serialized): mixed
    {
        return @unserialize($serialized);
    }

    /**
     * Bulk INSERT przez DBAL — jedno zapytanie na cały batch.
     * INSERT IGNORE (domyślnie) albo INSERT … ON DUPLICATE KEY UPDATE (--force) bez kolumn klucza.
     *
     * @param list<array<string, int|string|null>> $rows
     * @param list<string> $keyColumns
     */
    private function bulkInsert(string $table, array $rows, bool $force, array $keyColumns): void
    {
        if ($rows === []) {
            return;
        }

        $columns = array_keys($rows[0]);
        $placeholders = [];
        $values = [];
        foreach ($rows as $row) {
            $placeholders[] = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
            foreach ($row as $value) {
                $values[] = $value;
            }
        }

        $sql = ($force ? 'INSERT' : 'INSERT IGNORE') . " INTO $table (" . implode(', ', $columns) . ') VALUES '
            . implode(', ', $placeholders);
        if ($force) {
            $updateParts = [];
            foreach ($columns as $col) {
                if (!in_array($col, $keyColumns, true)) {
                    $updateParts[] = "$col=VALUES($col)";
                }
            }
            $sql .= ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updateParts);
        }

        $this->connection->executeStatement($sql, $values);
    }

    /**
     * Parsuje optionsHash w formacie: [test/]bv{ver}/gv{ver}/{lang}/{md5}
     * Zwraca [bv, gv, lang, test].
     *
     * @return array{string, string, string, string}
     */
    private function parseOptionsHash(string $optionsHash): array
    {
        $parts = explode('/', $optionsHash);
        // Sprawdzamy PIERWSZY segment — 'test' nie może być MD5 (tylko hex a-f 0-9)
        if ($parts[0] === 'test') {
            [$test, $bv, $gv, $lang] = array_pad($parts, 4, '');
        } else {
            [$bv, $gv, $lang] = array_pad($parts, 3, '');
            $test = '';
        }

        return [$bv, $gv, $lang, $test];
    }
}
