<?php

/**
 * GUI-Generic Builder
 * SourcesSync.php — klonowanie i aktualizacja repozytoriów GUI-Generic (dawniej init.sh)
 *
 * Synchronizacja działa jako root (konsola: deploy.sh, automation), bo repozytoria w app_data/github
 * należą do roota. Panel nie uruchamia gita — zapisuje zlecenie, które automation wykonuje w ciągu minuty.
 *
 * @author Goral64
 */

namespace App\Sources;

use App\Arduino\ArduinoCli;
use arduino_cli\EnumCpp;
use arduino_cli\GpioRules;
use App\Builder\BuilderVersion;
use App\Settings\SettingsProvider;
use App\State\SourceVersionStore;
use App\State\StateStore;
use Config\Version;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

use function array_keys;
use function count;
use function file_get_contents;
use function error_log;
use function glob;
use function implode;
use function is_writable;
use function file_put_contents;
use function is_dir;
use function is_file;
use function is_link;
use function preg_replace;
use function readlink;
use function str_replace;
use function str_starts_with;
use function trim;

final class SourcesSync
{
    public const REQUEST_FILE = 'sources-sync.request';

    /** Początek komunikatu wyniku, gdy usunięcie źródła czeka na koniec zadań w kolejce */
    public const POSTPONED = 'wyłączone — usunięcie odłożone';

    private const GIT_TIMEOUT = 600;
    private const DOCKER_SOCKET = '/var/run/docker.sock';

    private readonly Filesystem $filesystem;

    public function __construct(
        private readonly SettingsProvider $settings,
        private readonly ArduinoCli $arduino,
        private readonly StateStore $state,
        private readonly SourceVersionStore $versions,
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
        /** @var array<string, string> początkowe commity projektu źródeł (SourceIdentity::ROOTS; inne tylko w testach) */
        private readonly array $identityRoots = SourceIdentity::ROOTS,
    ) {
        $this->filesystem = new Filesystem();
    }

    /**
     * Repozytoria według ustawień github.* — po jednym na tryb (SourceMode), kolejność jak w dawnym init.sh.
     *
     * @return list<SourceTarget>
     */
    public function targets(): array
    {
        $targets = [];
        foreach (SourceMode::cases() as $mode) {
            $targets[] = new SourceTarget(
                $mode->directory(),
                $mode->libLink(),
                $mode->isConfigured($this->settings) ? $this->settings->get($mode->repositoryKey()) : null,
                $this->settings->get($mode->branchKey()),
                $this->settings->get($mode->tokenKey()),
                $mode,
            );
        }

        return $targets;
    }

    /**
     * Synchronizuje wszystkie repozytoria i zapisuje wynik w pliku stanu.
     */
    public function sync(string $actor): SyncReport
    {
        $this->configureGitUser();

        $results = [];
        $postponed = false;
        foreach ($this->targets() as $target) {
            $result = $target->isEnabled() ? $this->syncTarget($target) : $this->removeTarget($target);
            $postponed = $postponed || str_starts_with($result->message, self::POSTPONED);
            $results[] = $result;
        }
        // Usunięcie odłożone do końca zadań w kolejce — kolejna próba przy najbliższym przebiegu automation
        if ($postponed && $this->pendingRequest() === null) {
            $this->request($actor);
        }
        if ($results[0]->ok) {
            $results[] = $this->copyPartitions();
        }
        $report = new SyncReport($results, $actor, new DateTimeImmutable());
        $this->writeStatus($report);

        return $report;
    }

    /**
     * Tryby buildera dla panelu: adres, źródło i stan (aktywny / nieskonfigurowany / przygotowanie źródeł).
     *
     * @return list<array{label: string, url: string, source: string, state: string}>
     */
    public function modes(): array
    {
        $modes = [];
        foreach (SourceMode::cases() as $mode) {
            $configured = $mode->isConfigured($this->settings);
            $modes[] = [
                'label' => $mode->label(),
                'url' => $mode->urlPrefix() . '/',
                'source' => $configured
                    ? $this->settings->get($mode->repositoryKey()) . ' (' . $this->settings->get($mode->branchKey()) . ')'
                    : '—',
                'state' => match (true) {
                    !$configured && is_dir($mode->sourceDir($this->dataDir)) && $this->queuedJobs($mode) > 0
                        => 'wyłączony — usunięcie źródeł po zakończeniu zadań w kolejce (' . $this->queuedJobs($mode) . ')',
                    !$configured => $mode === SourceMode::Main ? 'nieskonfigurowany — formularz niedostępny (503)' : 'nieskonfigurowany (404)',
                    SourceIdentity::isRejected($mode->sourceDir($this->dataDir))
                        => 'odrzucony — ' . SourceIdentity::rejectionReason($mode->sourceDir($this->dataDir)) . ' (503)',
                    !$mode->isReady($this->dataDir, $this->settings) => 'przygotowanie źródeł (503)',
                    default => 'aktywny',
                },
            ];
        }

        return $modes;
    }

    /**
     * Wersja SuplaDevice w każdym repozytorium źródeł (null — brak repozytorium lub pliku wersji).
     *
     * @return array<string, string|null>
     */
    public function suplaDeviceVersions(): array
    {
        $versions = [];
        foreach ($this->targets() as $target) {
            $versions[$target->name] = SuplaDeviceVersion::fromSourceDir($this->githubDir() . '/' . $target->name);
        }

        return $versions;
    }

    /**
     * Czy trwa kompilacja (plik zadania *.sh.run w katalogu danych).
     */
    public function compilationInProgress(): bool
    {
        return (glob($this->dataDir . '/*.sh.run') ?: []) !== [];
    }

    /**
     * Zlecenie synchronizacji dla harmonogramu (panel, zmiana ustawień, start kontenerów).
     */
    public function request(string $actor): void
    {
        file_put_contents($this->dataDir . '/' . self::REQUEST_FILE, $actor);
    }

    public function pendingRequest(): ?string
    {
        $file = $this->dataDir . '/' . self::REQUEST_FILE;

        return is_file($file) ? trim((string) file_get_contents($file)) : null;
    }

    /**
     * Odbiera zlecenie (usuwa plik) i zwraca, kto je złożył.
     */
    public function takeRequest(): ?string
    {
        $actor = $this->pendingRequest();
        if ($actor !== null) {
            $this->filesystem->remove($this->dataDir . '/' . self::REQUEST_FILE);
        }

        return $actor;
    }

    /**
     * Wynik ostatniej synchronizacji.
     *
     * @return array{finished_at: string, actor: string, ok: bool, results: list<array{name: string, ok: bool, message: string}>}|null
     */
    public function lastStatus(): ?array
    {
        /** @var array{finished_at: string, actor: string, ok: bool, results: list<array{name: string, ok: bool, message: string}>}|null $status */
        $status = $this->state->get(StateStore::SOURCES_SYNC);

        return $status;
    }

    private function syncTarget(SourceTarget $target): SyncResult
    {
        $dir = $this->githubDir() . '/' . $target->name;
        try {
            if (!is_dir($dir . '/.git')) {
                // Katalog bez repozytorium (np. przerwane klonowanie) — klonowanie od nowa
                $this->filesystem->remove($dir);
                $this->filesystem->mkdir($this->githubDir());
                $this->git(['clone', '--branch', $target->branch, $target->cloneUrl(), $dir], $this->githubDir(), $target);
                // Obcy projekt nie zostaje na dysku — tryb pozostaje niedostępny („przygotowanie źródeł”)
                $root = $this->identityRoot($dir, 'HEAD', $target);
                if ($root === null) {
                    $this->filesystem->remove($dir);

                    return new SyncResult($target->name, false, SourceIdentity::rejectionMessage($this->withoutToken($target->cloneUrl()), $target->branch));
                }
                $action = 'sklonowano';
            } else {
                $previousUrl = trim($this->git(['remote', 'get-url', 'origin'], $dir, $target));
                // Adres ustawiany za każdym razem: zmiana repozytorium lub tokenu w ustawieniach
                $this->git(['remote', 'set-url', 'origin', $target->cloneUrl()], $dir, $target);
                $this->git(['fetch', 'origin'], $dir, $target);
                $remote = 'origin/' . $target->branch;
                // Obcy projekt: źródła zostają przy dotychczasowym commicie i adresie (skrypty kolejki pobierają
                // z origin), a tryb jest niedostępny do czasu poprawy ustawień
                $root = $this->identityRoot($dir, $remote, $target);
                if ($root === null) {
                    // Brak gałęzi to nie obcy projekt — inny komunikat, to samo zachowanie
                    $message = $this->refExists($dir, $remote, $target)
                        ? SourceIdentity::rejectionMessage($this->withoutToken($target->cloneUrl()), $target->branch)
                        : SourceIdentity::missingBranchMessage($this->withoutToken($target->cloneUrl()), $target->branch);
                    $this->git(['remote', 'set-url', 'origin', $previousUrl], $dir, $target);
                    SourceIdentity::record($dir, null, $message);

                    return new SyncResult($target->name, false, $message);
                }
                SourceIdentity::record($dir, $root);
                $local = $this->versionAt($dir, 'HEAD', $target);
                $origin = $this->versionAt($dir, $remote, $target);
                // Porównanie samych wersji — zamiana builder.json na builder.yaml z tą samą wersją to nie zmiana
                $unchanged = $this->withoutToken($previousUrl) === $this->withoutToken($target->cloneUrl())
                    && trim($this->git(['rev-parse', '--abbrev-ref', 'HEAD'], $dir, $target)) === $target->branch
                    && [$local['gui'], $local['json']] === [$origin['gui'], $origin['json']];
                // Tryby główne (/, /fork) tylko przy zmianie wersji (platformio.ini lub builder.json) — commity
                // bez podbicia wersji nie trafiają do buildera; testowe (/test, /fork-test) zawsze do HEAD gałęzi
                if ($target->mode?->isTest() !== true && $unchanged) {
                    $this->link($target, $dir);
                    $this->recordVersions($target, $dir);
                    $pending = trim($this->git(['rev-list', '--count', 'HEAD..' . $remote], $dir, $target));

                    return new SyncResult($target->name, true, "bez zmian ({$target->branch}): wersja {$origin['gui']}, {$origin['file']} {$origin['json']}"
                        . ($pending !== '0' ? ", na origin {$pending} commit(ów) bez zmiany wersji" : ''));
                }
                $this->git(['checkout', '-f', '-B', $target->branch, $remote], $dir, $target);
                $action = 'zaktualizowano';
            }
            $this->link($target, $dir);
            $this->recordVersions($target, $dir);
            SourceIdentity::record($dir, $root);
            $commit = trim($this->git(['log', '-1', '--format=%h %s'], $dir, $target));

            return new SyncResult($target->name, true, "{$action} ({$target->branch}): {$commit}");
        } catch (\RuntimeException $e) {
            return new SyncResult($target->name, false, $e->getMessage());
        }
    }

    /**
     * Pliki partycji z repozytorium gg do rdzenia ESP32 w kontenerze arduino_cli (dawny sync.sh);
     * wywoływane też po zmianie wersji rdzenia (App\Arduino\CoreInstaller).
     * Wymaga dostępu do Dockera — bez niego (kontener web) krok jest pomijany i wykona go scheduler.
     */
    public function copyPartitions(): SyncResult
    {
        if (!is_dir($this->githubDir() . '/gg/partitions')) {
            return new SyncResult('partycje', true, 'brak katalogu partitions w repozytorium');
        }
        if (!is_writable(self::DOCKER_SOCKET)) {
            return new SyncResult('partycje', true, 'pominięto — brak dostępu do Dockera (skopiuje scheduler)');
        }
        try {
            // Do faktycznie zainstalowanej wersji rdzenia ESP32 (wybór w panelu), nie do wersji z .env
            $this->arduino->shell(
                'for d in /root/.arduino15/packages/esp32/hardware/esp32/*/tools/partitions; do cp /app_data/github/gg/partitions/*.csv "$d/"; done',
            );
        } catch (\RuntimeException $e) {
            return new SyncResult('partycje', false, $e->getMessage());
        }

        return new SyncResult('partycje', true, 'skopiowano do rdzenia ESP32');
    }

    /**
     * Liczba zadań kompilacji trybu w kolejce (oczekujące, trwające, testowe). Nazwa pliku zadania to ścieżka
     * zamówienia z „/” zamienionym na „_”, np. fork_bv6.1_gv26.09.23_pl_<hash>.sh.run.
     */
    public function queuedJobs(SourceMode $mode): int
    {
        $prefix = $mode->orderPrefix() === '' ? '' : $mode->orderPrefix() . '_';

        return count(glob($this->dataDir . '/' . $prefix . 'bv*.sh*') ?: []);
    }

    private function removeTarget(SourceTarget $target): SyncResult
    {
        $dir = $this->githubDir() . '/' . $target->name;
        $link = $this->dataDir . '/code/' . $target->libLink;
        // Zadania tego trybu w kolejce kompilują się z tego katalogu — usunięcie dopiero po ich końcu
        // (tryb nie przyjmuje już nowych zamówień: nie jest skonfigurowany)
        $queued = $target->mode !== null && is_dir($dir) ? $this->queuedJobs($target->mode) : 0;
        if ($queued > 0) {
            return new SyncResult($target->name, true, self::POSTPONED . " — w kolejce zadań: {$queued}");
        }
        $removed = is_dir($dir);
        $this->filesystem->remove($dir);
        if (is_link($link)) {
            $this->filesystem->remove($link);
        }
        if ($target->mode !== null) {
            foreach ([$target->mode->guiVersionKey(), $target->mode->jsonVersionKey()] as $key) {
                $this->versions->remove($key);
            }
        }

        return new SyncResult($target->name, true, $removed ? 'wyłączone — katalog usunięty' : 'wyłączone');
    }

    /**
     * Wersje po synchronizacji (G i J z lokalnych źródeł, wersje buildera z pliku) — dotąd zapisywał je tylko Config\Version przy żądaniu
     * strony trybu, więc panel pokazywał wersje trybów dawno nieodwiedzanych. Źródła są wtedy zgodne z origin,
     * więc zapis nie zaburza wykrywania zmian wersji w Config\Version.
     */
    private function recordVersions(SourceTarget $target, string $dir): void
    {
        if ($target->mode === null) {
            return;
        }
        $gui = Version::guiVersionFrom((string) @file_get_contents($dir . '/platformio.ini'));
        if ($gui !== null) {
            $this->versions->set($target->mode->guiVersionKey(), $gui);
        }
        $config = BuilderFile::fromDir($dir);
        $this->versions->set($target->mode->jsonVersionKey(), (string) Version::jsonVersionFrom($config));
        // Pole gpio w builder.yaml wskazuje funkcje z enuma firmware — nieznana nazwa nie włączy żadnej opcji
        $unknown = GpioRules::fromConfig($config ?? [])->unknownFunctions(
            EnumCpp::getArrayFromSource($dir, 'src/template/tasmota_functions', 'FunctionNew'),
        );
        if ($unknown !== []) {
            error_log("{$target->name}: builder.yaml — w polu gpio funkcje spoza enum FunctionNew: " . implode(', ', $unknown));
        }
        $builder = BuilderVersion::current();
        $this->versions->set(SourceVersionStore::BUILDER, $builder->version);
        $this->versions->set(SourceVersionStore::BUILDER_BUILD, $builder->buildVersion);
    }

    private function link(SourceTarget $target, string $dir): void
    {
        $link = $this->dataDir . '/code/' . $target->libLink;
        $destination = $dir . '/lib';
        if (is_link($link) && readlink($link) === $destination) {
            return;
        }
        $this->filesystem->remove($link);
        $this->filesystem->mkdir($this->dataDir . '/code');
        $this->filesystem->symlink($destination, $link);
    }

    private function configureGitUser(): void
    {
        foreach (['user.name' => 'github.user_name', 'user.email' => 'github.user_email'] as $option => $key) {
            $value = $this->settings->get($key);
            if ($value !== '') {
                $this->git(['config', '--global', $option, $value], $this->dataDir, null);
            }
        }
    }

    /**
     * @param list<string> $arguments
     */
    private function git(array $arguments, string $cwd, ?SourceTarget $target): string
    {
        $process = new Process(['git', ...$arguments], $cwd, ['GIT_TERMINAL_PROMPT' => '0'], null, self::GIT_TIMEOUT);
        $process->run();
        if (!$process->isSuccessful()) {
            $message = trim($process->getErrorOutput() . ' ' . $process->getOutput());
            throw new \RuntimeException('git ' . ($arguments[0] ?? '') . ': ' . $this->mask($message, $target));
        }

        return $process->getOutput();
    }

    /**
     * Wersje w danej rewizji — jak w Config\Version: BUILD_VERSION z platformio.ini i version z builder.yaml
     * (a gdy go nie ma — z builder.json); brak pliku lub wpisu — „?”.
     *
     * @return array{gui: string, json: string, file: string}
     */
    private function versionAt(string $dir, string $ref, SourceTarget $target): array
    {
        $show = function (string $file) use ($dir, $ref, $target): string {
            try {
                return $this->git(['show', $ref . ':' . $file], $dir, $target);
            } catch (\RuntimeException) {
                return '';
            }
        };

        $name = BuilderFile::YAML;
        $content = $show($name);
        if ($content === '') {
            $name = BuilderFile::JSON;
            $content = $show($name);
        }

        return [
            'gui' => Version::guiVersionFrom($show('platformio.ini')) ?? '?',
            'json' => Version::jsonVersionFrom(BuilderFile::parse($content, $name)) ?? '?',
            'file' => $name,
        ];
    }

    private function refExists(string $dir, string $ref, SourceTarget $target): bool
    {
        try {
            $this->git(['rev-parse', '--verify', '--quiet', $ref], $dir, $target);

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    /**
     * Początkowy commit projektu, od którego pochodzi rewizja $ref; null — repozytorium to inny projekt.
     */
    private function identityRoot(string $dir, string $ref, SourceTarget $target): ?string
    {
        foreach (array_keys($this->identityRoots) as $root) {
            try {
                $this->git(['merge-base', '--is-ancestor', $root, $ref], $dir, $target);

                return $root;
            } catch (\RuntimeException) {
                // Brak commitu w repozytorium albo rewizja od niego nie pochodzi
            }
        }

        return null;
    }

    private function withoutToken(string $url): string
    {
        return (string) preg_replace('#^https://[^@/]+@#', 'https://', $url);
    }

    /**
     * Token nigdy nie trafia do komunikatów, dziennika ani pliku stanu.
     */
    private function mask(string $text, ?SourceTarget $target): string
    {
        if ($target?->token === null || $target->token === '') {
            return $text;
        }

        return str_replace($target->token, '***', $text);
    }

    private function writeStatus(SyncReport $report): void
    {
        $this->state->put(StateStore::SOURCES_SYNC, $report->toArray());
    }

    private function githubDir(): string
    {
        return $this->dataDir . '/github';
    }
}
