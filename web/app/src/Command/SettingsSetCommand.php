<?php

/**
 * GUI-Generic Builder
 * SettingsSetCommand.php — zapis ustawienia runtime w bazie
 * @author Goral64
 */

namespace App\Command;

use App\Notification\AdminNotifier;
use App\Panel\ActivityLogger;
use App\Settings\InvalidSettingValueException;
use App\Settings\SettingsProvider;
use App\Settings\UnknownSettingException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\EventListener\StopWorkerOnRestartSignalListener;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function microtime;
use function rtrim;
use function str_starts_with;
use function stream_get_contents;

use const STDIN;

#[AsCommand(
    name: 'app:settings:set',
    description: 'Zapisuje ustawienie runtime w bazie (sekret najlepiej przez --stdin)',
)]
class SettingsSetCommand extends Command
{
    public function __construct(
        private readonly SettingsProvider $settings,
        private readonly AdminNotifier $notifier,
        private readonly ActivityLogger $activity,
        #[Autowire(service: 'cache.messenger.restart_workers_signal')]
        private readonly CacheItemPoolInterface $restartSignal,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('key', InputArgument::REQUIRED, 'Klucz ustawienia')
            ->addArgument('value', InputArgument::OPTIONAL, 'Nowa wartość')
            ->addOption('stdin', null, InputOption::VALUE_NONE, 'Wczytaj wartość ze standardowego wejścia (bez śladu w historii poleceń)')
            ->addOption('remove', null, InputOption::VALUE_NONE, 'Usuń wartość z bazy (obowiązuje zmienna środowiskowa lub wartość domyślna)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var string $key */
        $key = $input->getArgument('key');
        /** @var string|null $value */
        $value = $input->getArgument('value');

        try {
            $this->settings->catalog()->get($key);
            if ($input->getOption('remove')) {
                $changed = $this->settings->remove($key);
            } else {
                if ($input->getOption('stdin')) {
                    $value = rtrim((string) stream_get_contents(STDIN), "\r\n");
                }
                if ($value === null) {
                    $io->error('Podaj wartość, --stdin lub --remove');

                    return Command::INVALID;
                }
                $changed = $this->settings->set($key, $value);
            }
        } catch (UnknownSettingException|InvalidSettingValueException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        if (!$changed) {
            $io->note("{$key}: bez zmian");

            return Command::SUCCESS;
        }
        $remove = (bool) $input->getOption('remove');
        $action = $remove ? 'usunięto z bazy' : 'zapisano';
        $source = $this->settings->source($key)->label();
        $this->activity->log($remove ? 'settings.remove' : 'settings.set', $key, "Źródło wartości po zmianie: {$source}.");
        $this->notifier->notify(
            "Zmiana konfiguracji: {$key}",
            "Ustawienie {$key}: {$action} (konsola).\nObecne źródło wartości: {$source}.",
        );
        $io->success("{$key}: {$action} (źródło: {$source})");
        // Harmonogram budowany jest przy starcie schedulera — zatrzymanie workera wczytuje nowe czasy
        if (str_starts_with($key, 'schedule.')) {
            $this->restartSignal->save($this->restartSignal->getItem(StopWorkerOnRestartSignalListener::RESTART_REQUESTED_TIMESTAMP_KEY)->set(microtime(true)));
            $io->note('Scheduler uruchomi się ponownie z nowymi czasami (do minuty).');
        }

        return Command::SUCCESS;
    }
}
