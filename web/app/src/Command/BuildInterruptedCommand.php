<?php

/**
 * GUI-Generic Builder
 * BuildInterruptedCommand.php — kompilacje przerwane w trakcie (plik zadania .sh.run bez procesu kompilacji)
 *
 * Wywołuje ją skrypt kolejki (gui-generic-builder.sh), gdy zadanie .sh.run nie ma procesu w kontenerze kompilacji
 * (arduino_cli albo platformio) — np. po restarcie kontenera albo braku miejsca na dysku. Bez tego martwe zadania
 * zajmowały miejsca w limicie równoległych kompilacji i kolejka stawała. Z opcją --orphans (harmonogram) zamyka
 * wpisy historii „w toku”, których zadanie zniknęło z kolejki, a wyniku nikt nie zapisał.
 *
 * @author Goral64
 */

namespace App\Command;

use App\Entity\CompileRun;
use App\Notification\AdminNotifier;
use App\Repository\CompileRunRepository;
use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Service\TransientBuildErrors;
use App\Sources\SourceMode;
use App\State\SourceVersionStore;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

use function basename;
use function glob;
use function file_get_contents;
use function is_file;
use function preg_match;
use function rename;
use function sprintf;
use function str_replace;
use function unlink;

#[AsCommand(
    name: 'app:build:interrupted',
    description: 'Kompilacja przerwana w trakcie: zamyka wpis historii, sprząta katalog roboczy i ponawia albo porzuca zadanie',
)]
class BuildInterruptedCommand extends Command
{
    /** Ile razy przerwana kompilacja wraca do kolejki; kolejne przerwanie kończy ją błędem */
    public const MAX_RETRIES = 2;

    /** Sygnatura błędu porzuconej kompilacji — app:build:notify-errors jej nie wysyła (to nie błąd kodu) */
    public const ERROR_SIGNATURE = 'interrupted';

    /** Wpis „w toku” bez zadania w kolejce starszy niż tyle minut jest osierocony */
    public const ORPHAN_MINUTES = 30;

    public function __construct(
        private readonly CompileRunRepository $runs,
        private readonly FirmwareBuildRepository $builds,
        private readonly FirmwareBuildVersionRepository $versions,
        private readonly TransientBuildErrors $transient,
        private readonly SourceVersionStore $sourceVersions,
        private readonly AdminNotifier $notifier,
        #[Autowire('%env(DATA_DIR)%')]
        private readonly string $dataDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::OPTIONAL, 'Plik zadania .sh.run w katalogu danych (nazwa albo ścieżka)');
        $this->addOption('orphans', null, InputOption::VALUE_NONE, 'Zamknij wpisy historii „w toku” bez zadania w kolejce');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($input->getOption('orphans')) {
            return $this->closeOrphans($io, $output);
        }

        $file = $input->getArgument('file');
        $name = basename(is_string($file) ? $file : '');
        // Nazwa zadania = ścieżka wersji z „_” zamiast „/”: [tryb_]bv…_gv…_<język>_<hash>.sh.run
        $match = [];
        if (preg_match('/^((?:[a-z-]+_)?bv[^_\/]+_gv([^_\/]+)_[a-z]{2,5}_([0-9a-f]{32}))\.sh\.run$/', $name, $match) !== 1) {
            $io->error("Nieprawidłowa nazwa zadania: {$name}");

            return Command::FAILURE;
        }
        [, $job, $guiVer, $hash] = $match;
        $runFile = $this->dataDir . '/' . $name;
        if (!is_file($runFile)) {
            $io->text("{$name} — brak pliku, kompilacja już się zakończyła");

            return Command::SUCCESS;
        }
        $path = str_replace('_', '/', $job);

        $run = $this->runs->findRunning($hash);
        if ($run !== null) {
            $run->finish(CompileRun::RESULT_INTERRUPTED);
            $this->runs->save($run);
        }
        // Katalog roboczy przerwanej kompilacji — skrypt kopiuje źródła do istniejącego katalogu (cp -r src …),
        // więc ponowienie bez sprzątania budowało src/src i kończyło się błędem „multiple definition”
        // Rozpakowane źródła zamówienia — kolejka rozpakuje je od nowa przy ponowieniu; pio_ — kopia źródeł PlatformIO
        (new Filesystem())->remove([
            $this->dataDir . '/code/GUI-Generic_' . $job,
            $this->dataDir . '/code/zrodla_' . $job,
            $this->dataDir . '/code/pio_' . $job,
        ]);

        // Źródła trybu są już w innej wersji — ponowienie zadania bez zapisanego commitu (sprzed tej zmiany)
        // skompilowałoby nowy kod pod starą wersją; zadanie z commitem kompiluje zawsze swoje źródła
        $current = $this->sourceVersions->get(SourceMode::fromOrderPath($path)->guiVersionKey());
        if ($current !== null && $current !== $guiVer && !self::hasCommit($runFile)) {
            unlink($runFile);
            $version = $this->versions->findByPath($path);
            if ($version !== null) {
                $this->transient->discard($version);
            }
            $this->setBuildStatus($hash, $path, 'outdated');
            $io->text("{$job} — przerwana, źródła w wersji {$current}: zadanie usunięte, następne zamówienie skompiluje ją od nowa");

            return Command::SUCCESS;
        }

        $interrupted = $this->runs->countInterrupted($hash, $guiVer);
        if ($interrupted <= self::MAX_RETRIES) {
            rename($runFile, $this->dataDir . '/' . $job . '.sh');
            $io->text("{$job} — przerwana ({$interrupted}. raz), z powrotem w kolejce");

            return Command::SUCCESS;
        }

        $this->abandon($hash, $path, $runFile, $interrupted);
        $io->warning("{$job} — przerwana {$interrupted} razy, porzucona (błąd kompilacji, powiadomienie administratora)");

        return Command::SUCCESS;
    }

    /**
     * Czy zadanie ma zapisany commit źródeł (ZRODLA_COMMIT, od buildera 26.10.06).
     */
    private static function hasCommit(string $runFile): bool
    {
        return preg_match('/^ZRODLA_COMMIT=[0-9a-f]{40}$/m', (string) file_get_contents($runFile)) === 1;
    }

    /**
     * Porzucenie zadania: wersja z błędem i czytelnym opisem (widocznym przy zamówieniu), powiadomienie administratora.
     */
    private function abandon(string $hash, string $path, string $runFile, int $interrupted): void
    {
        unlink($runFile);
        $version = $this->versions->findByPath($path);
        if ($version !== null) {
            $version->setStatus('error')
                ->setErrorSignature(self::ERROR_SIGNATURE)
                ->setErrorLog(sprintf(
                    "Kompilacja przerwana %d razy (np. restart serwera albo brak miejsca na dysku) i porzucona.\n"
                    . "Interrupted %d times (server restart or no disk space) - build abandoned.",
                    $interrupted,
                    $interrupted,
                ));
            $this->versions->save($version);
        }
        $this->setBuildStatus($hash, $path, 'error');

        $build = $this->builds->findByHash($hash);
        $this->notifier->notify(
            'Kompilacja porzucona po przerwaniach',
            sprintf(
                "Kompilacja przerwana %d razy (limit ponowień: %d), porzucona.\n\nWersja: %s\nPłytka: %s\n\n"
                . "Zamówienie ma status błędu z opisem przerwania. Sprawdź serwer (miejsce na dysku, restarty kontenerów),\n"
                . "a potem usuń wersję, żeby następne zamówienie skompilowało ją od nowa.",
                $interrupted,
                self::MAX_RETRIES,
                $path,
                $build?->getBoard() ?? '?',
            ),
        );
    }

    /**
     * Status zamówienia — tylko gdy jego bieżąca wersja to ta przerwana.
     */
    private function setBuildStatus(string $hash, string $path, string $status): void
    {
        $build = $this->builds->findByHash($hash);
        if ($build !== null && $build->getHashUrl() === $path) {
            $build->setStatus($status);
            $this->builds->save($build);
        }
    }

    /**
     * Wpisy „w toku” starsze niż ORPHAN_MINUTES, bez zadania .sh/.sh.run w kolejce — padł skrypt kolejki, więc
     * app:build:set-status nie został wywołany. Ustala wynik tak samo jak po zwykłej kompilacji.
     */
    private function closeOrphans(SymfonyStyle $io, OutputInterface $output): int
    {
        $limit = new DateTimeImmutable(sprintf('-%d minutes', self::ORPHAN_MINUTES));
        $closed = 0;
        foreach ($this->runs->findAllRunning() as $run) {
            if ($run->getStartedAt() > $limit || (glob($this->dataDir . '/*_' . $run->getHash() . '.sh*') ?: []) !== []) {
                continue;
            }
            $setStatus = $this->getApplication()?->find('app:build:set-status');
            if ($setStatus === null) {
                break;
            }
            $setStatus->run(new ArrayInput(['hash' => $run->getHash()]), $output);
            if (!$run->isRunning()) {
                $closed++;
            }
        }
        $io->text($closed > 0 ? "Zamknięto osieroconych wpisów: {$closed}" : 'Brak osieroconych wpisów historii.');

        return Command::SUCCESS;
    }
}
