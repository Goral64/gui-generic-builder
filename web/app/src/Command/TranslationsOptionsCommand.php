<?php

/**
 * GUI-Generic Builder
 * TranslationsOptionsCommand.php — utrzymanie tłumaczeń opisów opcji (języki inne niż pl i en)
 *
 * Teksty źródłowe: builder.yaml wszystkich trybów (lokalne klony w app_data/github). Tłumaczenia:
 * translations/options.<język>.xlf. Raport: przetłumaczone, brakujące (tryb główny / wszystkie), nieużywane.
 * Przebieg tłumaczenia: --export → uzupełnienie pól target → --import → przegląd → commit → wdrożenie z gita.
 *
 * @author Goral64
 */

namespace App\Command;

use App\Notification\AdminNotifier;
use App\Sources\BuilderFile;
use App\Sources\SourceMode;
use App\State\StateStore;
use App\Translation\OptionCatalog;
use App\Translation\OptionTexts;
use Config\Languages;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

use function array_diff;
use function array_diff_key;
use function array_filter;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function explode;
use function file_put_contents;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function sha1;
use function sort;
use function sprintf;
use function trim;

#[AsCommand(
    name: 'app:translations:options',
    description: 'Tłumaczenia opisów opcji z builder.yaml na języki inne niż pl i en: raport, eksport, import, porządki',
)]
class TranslationsOptionsCommand extends Command
{
    /** Ostatnio zgłoszone braki trybu głównego — e-mail tylko przy zmianie */
    public const STATE = 'translations.options_missing';

    /** Języki z tekstami w builder.yaml — reszta jest w builderze */
    private const SOURCE_LANGUAGES = ['pl', 'en'];

    private readonly OptionCatalog $catalog;

    public function __construct(
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
        #[Autowire('%kernel.project_dir%/translations')]
        string $translationsDir,
        private readonly AdminNotifier $notifier,
        private readonly StateStore $state,
    ) {
        parent::__construct();
        $this->catalog = new OptionCatalog($translationsDir);
    }

    protected function configure(): void
    {
        $this
            ->addOption('lang', null, InputOption::VALUE_REQUIRED, 'Języki rozdzielone przecinkami (domyślnie wszystkie poza pl i en)')
            ->addOption('from-builder-yaml', null, InputOption::VALUE_NONE, 'Przenieś dawne tłumaczenia z builder.yaml (pola es/de/fr…) — bez nadpisywania istniejących')
            ->addOption('export', null, InputOption::VALUE_REQUIRED, 'Zapisz brakujące tłumaczenia do pliku YAML (pola target do uzupełnienia)')
            ->addOption('import', null, InputOption::VALUE_REQUIRED, 'Dopisz tłumaczenia z pliku YAML (format jak --export)')
            ->addOption('prune', null, InputOption::VALUE_NONE, 'Usuń tłumaczenia tekstów, których nie ma już w żadnym trybie')
            ->addOption('notify', null, InputOption::VALUE_NONE, 'Powiadom administratora o brakach w trybie głównym (tylko gdy się zmieniły)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $languages = $this->languages($input->getOption('lang'));
        $configs = $this->configs();
        if ($configs === []) {
            $io->warning('Brak builder.yaml w źródłach trybów — nic do sprawdzenia.');

            return Command::SUCCESS;
        }
        $texts = $this->texts($configs);
        $mainSources = array_keys($this->texts(array_intersect_key($configs, [SourceMode::Main->value => true])));

        if ($input->getOption('from-builder-yaml')) {
            foreach ($languages as $language) {
                $entries = $this->catalog->load($language);
                $added = 0;
                foreach ($configs as $config) {
                    foreach (OptionTexts::legacyTranslations($config, $language) as $source => $target) {
                        if (!isset($entries[$source]) && isset($texts[$source])) {
                            $entries[$source] = ['target' => $target, 'place' => $texts[$source]['place'], 'pl' => $texts[$source]['pl']];
                            $added++;
                        }
                    }
                }
                $this->catalog->save($language, $entries);
                $io->text(sprintf('%s: przeniesiono z builder.yaml %d', $language, $added));
            }
        }

        $import = $input->getOption('import');
        if (is_string($import) && $import !== '') {
            $this->import($import, $languages, $texts, $io);
        }

        if ($input->getOption('prune')) {
            foreach ($languages as $language) {
                $entries = $this->catalog->load($language);
                $kept = array_intersect_key($entries, $texts);
                if (count($kept) !== count($entries)) {
                    $this->catalog->save($language, $kept);
                }
                $io->text(sprintf('%s: usunięto nieużywanych %d', $language, count($entries) - count($kept)));
            }
        }

        $export = $input->getOption('export');
        if (is_string($export) && $export !== '') {
            $this->export($export, $languages, $texts, $io);
        }

        $rows = [];
        $mainMissing = [];
        foreach ($languages as $language) {
            $entries = $this->catalog->load($language);
            $missing = array_diff_key($texts, $entries);
            $mainMissing[$language] = array_values(array_diff($mainSources, array_keys($entries)));
            $rows[] = [
                $language,
                count($texts),
                count($texts) - count($missing),
                count($mainMissing[$language]),
                count($missing),
                count(array_diff_key($entries, $texts)),
            ];
        }
        $io->table(['Język', 'Teksty', 'Przetłumaczone', 'Brak (tryb główny)', 'Brak (wszystkie tryby)', 'Nieużywane'], $rows);

        if ($input->getOption('notify')) {
            $this->notify($mainMissing, $texts, $io);
        }

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function languages(mixed $option): array
    {
        $all = array_values(array_diff(Languages::SUPPORTED_LANGUAGES, self::SOURCE_LANGUAGES));
        if (!is_string($option) || trim($option) === '') {
            return $all;
        }
        $chosen = array_values(array_filter(array_map('trim', explode(',', $option)), static fn(string $lang): bool => in_array($lang, $all, true)));
        if ($chosen === []) {
            throw new \InvalidArgumentException('Nieznane języki: ' . $option . ' (dostępne: ' . implode(', ', $all) . ')');
        }

        return $chosen;
    }

    /**
     * builder.yaml trybów, które mają sklonowane źródła.
     *
     * @return array<string, array<mixed>>
     */
    private function configs(): array
    {
        $configs = [];
        foreach (SourceMode::cases() as $mode) {
            $config = BuilderFile::fromDir($this->dataDir . '/github/' . $mode->directory());
            if (is_array($config)) {
                $configs[$mode->value] = $config;
            }
        }

        return $configs;
    }

    /**
     * Teksty źródłowe wszystkich podanych plików (pierwsze wystąpienie wyznacza miejsce i tekst polski).
     *
     * @param array<string, array<mixed>> $configs
     * @return array<string, array{place: string, pl: string}>
     */
    private function texts(array $configs): array
    {
        $texts = [];
        foreach ($configs as $config) {
            foreach (OptionTexts::fromConfig($config) as $text) {
                $texts[$text['source']] ??= ['place' => $text['place'], 'pl' => $text['pl']];
            }
        }

        return $texts;
    }

    /**
     * @param list<string> $languages
     * @param array<string, array{place: string, pl: string}> $texts
     */
    private function export(string $file, array $languages, array $texts, SymfonyStyle $io): void
    {
        $export = [];
        foreach ($languages as $language) {
            $missing = array_diff_key($texts, $this->catalog->load($language));
            foreach ($missing as $source => $text) {
                $export[$language][] = ['place' => $text['place'], 'en' => $source, 'pl' => $text['pl'], 'target' => ''];
            }
        }
        if (file_put_contents($file, Yaml::dump($export, 4, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK)) === false) {
            throw new \RuntimeException("Nie można zapisać {$file}");
        }
        $io->text(sprintf('Zapisano brakujące tłumaczenia: %s', $file));
    }

    /**
     * @param list<string> $languages
     * @param array<string, array{place: string, pl: string}> $texts
     */
    private function import(string $file, array $languages, array $texts, SymfonyStyle $io): void
    {
        $data = Yaml::parseFile($file);
        if (!is_array($data)) {
            throw new \InvalidArgumentException("Nieprawidłowy plik: {$file}");
        }
        foreach ($languages as $language) {
            $items = $data[$language] ?? null;
            if (!is_array($items)) {
                continue;
            }
            $entries = $this->catalog->load($language);
            $added = 0;
            $unknown = 0;
            foreach ($items as $item) {
                $source = is_array($item) && is_string($item['en'] ?? null) ? $item['en'] : '';
                $target = is_array($item) && is_string($item['target'] ?? null) ? trim($item['target']) : '';
                if ($source === '' || $target === '') {
                    continue;
                }
                if (!isset($texts[$source])) {
                    // Tekst angielski zmienił się po eksporcie — tłumaczenie byłoby nieaktualne
                    $unknown++;
                    continue;
                }
                $entries[$source] = ['target' => $target, 'place' => $texts[$source]['place'], 'pl' => $texts[$source]['pl']];
                $added++;
            }
            $this->catalog->save($language, $entries);
            $io->text(sprintf('%s: dopisano %d, pominięto (brak tekstu w builder.yaml) %d', $language, $added, $unknown));
        }
    }

    /**
     * @param array<string, list<string>> $mainMissing
     * @param array<string, array{place: string, pl: string}> $texts
     */
    private function notify(array $mainMissing, array $texts, SymfonyStyle $io): void
    {
        $missing = array_filter($mainMissing);
        $lines = [];
        foreach ($missing as $language => $sources) {
            $places = [];
            foreach ($sources as $source) {
                $places[] = $texts[$source]['place'] ?? $source;
            }
            sort($places);
            $lines[] = sprintf('%s (%d): %s', $language, count($places), implode(', ', $places));
        }
        $signature = sha1(implode("\n", $lines));
        if (($this->state->get(self::STATE)['signature'] ?? '') === $signature) {
            $io->text('Braki bez zmian od ostatniego powiadomienia.');

            return;
        }
        if ($lines !== []) {
            $this->notifier->notify(
                'Brak tłumaczeń opisów opcji',
                "Tryb główny ma w builder.yaml teksty bez tłumaczenia — strona pokazuje je po angielsku.\n\n"
                . implode("\n", $lines)
                . "\n\nUzupełnienie: php bin/console app:translations:options --export=… → tłumaczenie → --import=…\n",
            );
            $io->text('Wysłano powiadomienie o brakach.');
        }
        $this->state->put(self::STATE, ['signature' => $signature, 'missing' => $lines]);
    }
}
