<?php

/**
 * GUI-Generic Builder
 * BuildCheckGuidCommand.php — czy ponowienie zamówienia przez GUID daje ten sam GUID (symulacja formularza)
 *
 * Dla każdego zamówienia: odpowiedź „getFromGuid” → to, co formularz z niej zaznaczy (tylko checkboxy obecne
 * na stronie, wszystkie inne odznaczone) → GUID liczony tak jak przy zamówieniu. Nic nie zapisuje.
 *
 * @author Goral64
 */

namespace App\Command;

use App\Repository\CounterRepository;
use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Sources\SourceMode;
use Config\Languages;
use arduino_cli\Build;
use App\Firmware\GuidBoard;
use App\Firmware\Hash;
use App\Firmware\Options;
use arduino_cli\StoredOptions;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function array_keys;
use function array_map;
use function array_slice;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function ksort;
use function str_starts_with;

#[AsCommand(
    name: 'app:build:check-guid',
    description: 'Sprawdza, czy ponowienie zamówień przez GUID daje ten sam GUID (symulacja formularza, bez zapisu)',
)]
class BuildCheckGuidCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly FirmwareBuildRepository $builds,
        private readonly FirmwareBuildVersionRepository $versions,
        private readonly CounterRepository $counters,
        /** @var \Closure(): Options */
        #[AutowireServiceClosure(Options::class)]
        private readonly \Closure $options,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Ile ostatnich zamówień sprawdzić', '1000');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $limit = $input->getOption('limit');
        $limit = is_string($limit) ? (int) $limit : 1000;

        // Odczyt zamówień z bazy (GuidBoard::verify → Hash::getFromMetaFile)
        Hash::setRepository($this->builds);
        // Checkboxy obecne na stronie: opcje z builder.json (taktowanie ESP8266 zawsze 160 MHz, bez checkboxa)
        $onPage = [];
        $available = ($this->options)()->getAvailable();
        foreach (is_array($available) ? $available : [] as $options) {
            foreach (is_array($options) ? $options : [] as $name => $label) {
                $onPage[(string) $name] = true;
            }
        }
        $formOptions = ($this->options)()->getFormOptions();
        $replacements = ($this->options)()->getReplacements();
        // Wszystkie języki — ponowienie liczone w języku zamówienia (Languages::firmwareLanguage() bierze ?lang)
        /** @var list<array{hash: string, hash_url: string, board: string, fcpu: string, json_board: string, json_definition: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            "SELECT hash, hash_url, board, fcpu, json_board, json_definition FROM firmware_builds
             WHERE status IN ('ready', 'outdated') AND test_mode = 0 ORDER BY created_at DESC LIMIT " . $limit,
        );

        $stats = [];
        $examples = [];
        foreach ($rows as $row) {
            // Tylko zamówienia trybu, w którym działa komenda (konsola: tryb główny) — GUID zawiera tryb
            if (SourceMode::fromOrderPath($row['hash_url']) !== SourceMode::current()) {
                continue;
            }
            $response = GuidBoard::verify($row['hash']);
            if (!is_array($response) || empty($response['success'])) {
                $stats['nie wczytuje się'] = ($stats['nie wczytuje się'] ?? 0) + 1;
                continue;
            }
            $checked = [];
            $ordered = [];
            foreach (is_array($response['options'] ?? null) ? $response['options'] : [] as $option) {
                $name = is_array($option) && is_string($option['name'] ?? null) ? $option['name'] : '';
                if ($name === '' || !is_array($option) || ($option['checked'] ?? false) !== true) {
                    continue;
                }
                $ordered[] = $name;
                if (isset($onPage[$name])) {
                    $checked[] = $name;
                }
            }
            // Opcje zamówienia wycofane z builder.json — rozpoznane tak samo jak przy wczytaniu GUID (GuidBoard)
            $carried = StoredOptions::resolve($ordered, $formOptions, $replacements, [...GUI_DEF_FLAGS, 'TEMPLATE_BOARD_JSON', Build::PLATFORMIO_OPTION]);
            $_GET['lang'] = Languages::orderLanguage($row['hash_url']);
            $guid = (new Build($this->builds, $this->versions, $this->counters))->previewGuid([
                'board' => 'GUID_DEFINED',
                'board_guid' => $response['boardGuid'] ?? '',
                'guid_definition' => $row['hash'],
                'flash-size' => $response['flashSizeSelected'] ?? '',
                'checkbox' => $checked,
            ]);
            $reason = self::reason($row, $guid, $carried);
            $stats[$reason] = ($stats[$reason] ?? 0) + 1;
            if ($reason !== 'zgodny' && count($examples) < 10) {
                $examples[] = [$row['hash'], $guid, $reason];
            }
        }
        ksort($stats);
        $io->table(['Wynik', 'Zamówień'], array_map(null, array_keys($stats), array_values($stats)));
        if ($examples !== []) {
            $io->table(['GUID zamówienia', 'GUID po ponowieniu', 'Rodzaj'], array_slice($examples, 0, 10));
        }

        return Command::SUCCESS;
    }

    /**
     * Wynik ponowienia zamówienia; przy innym GUID — przyczyna, sprawdzane po kolei
     *
     * @param array{hash: string, board: string, fcpu: string, json_board: string, json_definition: string} $row
     */
    public static function reason(array $row, string $guid, StoredOptions $carried): string
    {
        return match (true) {
            $guid === $row['hash'] => 'zgodny',
            $row['json_board'] !== '' => 'INNY: szablon JSON',
            !in_array($row['json_definition'], ['', '""'], true) => 'INNY: JSON użytkownika',
            str_starts_with($row['board'], 'esp8266') && $row['fcpu'] !== '' => 'INNY: taktowanie 160 MHz',
            $carried->replaced !== [] || $carried->missing !== [] => 'INNY: opcje wycofane z builder.json',
            default => 'INNY: inna przyczyna',
        };
    }
}
