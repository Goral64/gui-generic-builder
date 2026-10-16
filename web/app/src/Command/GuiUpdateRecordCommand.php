<?php

/**
 * GUI-Generic Builder
 * GuiUpdateRecordCommand.php — zapisuje wynik aktualizacji źródeł GUI-Generic
 * Wywoływana przez gui-generic-builder.sh po wykonaniu skryptu aktualizacji;
 * same skrypty nadal uruchamia automation.
 * @author Goral64
 */

namespace App\Command;

use App\Entity\GuiUpdate;
use App\Monitoring\GuiUpdateOutput;
use App\Notification\AdminNotifier;
use App\Repository\GuiUpdateRepository;
use App\State\SourceVersionStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function in_array;
use function is_scalar;
use function is_string;
use function mb_substr;
use function sprintf;
use function str_replace;
use function stream_get_contents;
use function trim;

use const STDIN;

#[AsCommand(
    name: 'app:gui:update-recorded',
    description: 'Zapisuje w historii wynik aktualizacji źródeł GUI-Generic (tabela gui_updates)',
)]
class GuiUpdateRecordCommand extends Command
{
    /** Wyjście skryptu bywa długie — w bazie wystarcza początek */
    private const OUTPUT_LIMIT = 8000;

    public function __construct(
        private readonly GuiUpdateRepository $updates,
        private readonly AdminNotifier $notifier,
        private readonly SourceVersionStore $versions,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('instance', InputArgument::REQUIRED, 'Instancja źródeł: guiVer, guiVerTest, guiVerFork, guiVerTestFork')
            ->addOption('exit-code', null, InputOption::VALUE_REQUIRED, 'Kod wyjścia skryptu aktualizacji', '0')
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Wyjście skryptu (zamiast standardowego wejścia)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $instance = $input->getArgument('instance');
        $instance = is_string($instance) ? $instance : '';

        $exitCodeOption = $input->getOption('exit-code');
        $exitCode = is_scalar($exitCodeOption) ? (int) $exitCodeOption : 0;

        $scriptOutput = $this->readOutput($input);
        $result = $exitCode === 0 ? GuiUpdate::RESULT_OK : GuiUpdate::RESULT_ERROR;

        $parsed = GuiUpdateOutput::fromScriptOutput($scriptOutput);
        $update = (new GuiUpdate($instance, $result, mb_substr($scriptOutput, 0, self::OUTPUT_LIMIT)))
            ->describe($parsed->fromVersion, $parsed->toVersion, $parsed->commit);
        $this->updates->save($update);

        $summary = sprintf(
            '%s: %s → %s%s',
            $instance,
            $parsed->fromVersion !== '' ? $parsed->fromVersion : '?',
            $parsed->toVersion !== '' ? $parsed->toVersion : '?',
            $parsed->commit !== null ? ' (' . $parsed->commit . ')' : '',
        );

        if ($update->isFailed()) {
            $io->warning('Aktualizacja nie powiodła się — ' . $summary);
            $this->restoreVersion($io, $instance, $parsed->fromVersion);
            // Wersja builder.json tego samego trybu (guiVer… → jsonVer…)
            if ($parsed->fromJson !== '') {
                $this->restoreVersion($io, str_replace('guiVer', 'jsonVer', $instance), $parsed->fromJson);
            }
            $this->notifier->notify(
                'Nieudana aktualizacja źródeł GUI-Generic',
                $summary . "\n\nKod wyjścia: " . $exitCode . "\n\n" . $scriptOutput,
            );

            return Command::SUCCESS;
        }

        $io->success('Zapisano aktualizację — ' . $summary);

        return Command::SUCCESS;
    }

    /**
     * Config\Version zapisuje nową wersję już przy zleceniu aktualizacji. Po niepowodzeniu wraca poprzednia,
     * dzięki czemu kolejne sprawdzenie znów zobaczy różnicę i ponowi aktualizację.
     */
    private function restoreVersion(SymfonyStyle $io, string $instance, string $previous): void
    {
        if ($previous === '' || !in_array($instance, SourceVersionStore::INSTANCES, true)) {
            $io->note('Nie przywrócono poprzedniej wersji — brak jej w wyjściu skryptu albo nieznana instancja');

            return;
        }
        $this->versions->set($instance, $previous);
        $io->text("Przywrócono poprzednią wersję {$instance}: {$previous}");
    }

    private function readOutput(InputInterface $input): string
    {
        $option = $input->getOption('output');
        if (is_string($option) && $option !== '') {
            return trim($option);
        }

        $stdin = stream_get_contents(STDIN);

        return is_string($stdin) ? trim($stdin) : '';
    }
}
