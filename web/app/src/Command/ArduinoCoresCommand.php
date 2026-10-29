<?php

/**
 * GUI-Generic Builder
 * ArduinoCoresCommand.php — lista zainstalowanych rdzeni Arduino (dawniej makeCores.sh)
 * @author Goral64
 */

namespace App\Command;

use App\Arduino\ArduinoCli;
use App\Arduino\ArduinoCliReleases;
use App\Arduino\CatalogBuilder;
use App\Arduino\CatalogStorage;
use App\Arduino\PlatformCoreResolver;
use App\Arduino\PlatformioSources;
use App\Platformio\PlatformioReleases;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function array_keys;
use function array_pad;
use function explode;
use function array_map;
use function implode;
use function is_array;
use function is_string;
use function str_contains;
use function trim;
use function sprintf;

#[AsCommand(
    name: 'app:arduino:cores',
    description: 'Zapisuje listę zainstalowanych rdzeni Arduino w bazie (app_state)',
)]
class ArduinoCoresCommand extends Command
{
    public function __construct(
        private readonly ArduinoCli $cli,
        private readonly CatalogBuilder $builder,
        private readonly CatalogStorage $storage,
        private readonly ArduinoCliReleases $cliReleases,
        private readonly PlatformioSources $platformio,
        private readonly PlatformCoreResolver $resolver,
        private readonly PlatformioReleases $platformioReleases,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        // Świeży indeks — „najnowsza” i lista wersji do wyboru w panelu; brak sieci nie przerywa zapisu listy
        try {
            $this->cli->shell('arduino-cli core update-index');
        } catch (\RuntimeException $e) {
            $io->warning('Nie odświeżono indeksu rdzeni: ' . $e->getMessage());
        }
        // Wersje rdzeni dla platform z platformio.ini (panel czyta je potem z bazy, bez sieci)
        $platforms = $this->resolver->refresh($this->platformio->esp8266Platforms());
        foreach ($platforms as $platform => $core) {
            $io->text(sprintf('%-28s rdzeń wg platformio.ini: %s', $platform, $core));
        }
        // Najnowsze PlatformIO Core i pioarduino — tylko informacja w panelu (wersje wybiera platformio.ini i obraz)
        $latest = $this->platformioReleases->refresh();
        $io->text(sprintf('PlatformIO Core najnowszy: %s, pioarduino najnowszy: %s', $latest['core'] ?: '?', $latest['esp32'] ?: '?'));
        $version = $this->cli->json(['version'])['VersionString'] ?? '';
        $coreList = $this->cli->json(['core', 'list']);
        $cores = $this->builder->cores(
            $coreList,
            is_string($version) ? $version : '',
            $this->releases($coreList),
            $this->cliReleases->fetch(),
            $this->baseVersions(),
        );
        $file = $this->storage->save(CatalogStorage::CORES, $cores);

        foreach ($cores as $name => $core) {
            $io->text(sprintf('%-10s %-18s zainstalowany %-8s najnowszy %-8s do wyboru: %s', $name, $core['id'], $core['installed'], $core['latest'], implode(' ', $core['available'])));
        }
        $io->success("Zapisano w {$file}");

        return Command::SUCCESS;
    }

    /**
     * Wydania zainstalowanych rdzeni ESP z `arduino-cli core search <id> --all`.
     *
     * @param array<mixed> $coreList
     * @return array<string, list<string>>
     */
    private function releases(array $coreList): array
    {
        $releases = [];
        $platforms = $coreList['platforms'] ?? [];
        foreach (is_array($platforms) ? $platforms : [] as $platform) {
            $id = is_array($platform) ? ($platform['id'] ?? null) : null;
            if (!is_string($id) || !str_contains($id, 'esp')) {
                continue;
            }
            try {
                $found = $this->cli->json(['core', 'search', $id, '--all'])['platforms'] ?? [];
            } catch (\RuntimeException) {
                continue;
            }
            foreach (is_array($found) ? $found : [] as $candidate) {
                if (is_array($candidate) && ($candidate['id'] ?? null) === $id && is_array($candidate['releases'] ?? null)) {
                    $releases[$id] = array_map('strval', array_keys($candidate['releases']));
                }
            }
        }

        return $releases;
    }

    /**
     * Wersje bazowe — zainstalowane w obrazie arduino-cli z .env (zmienne środowiskowe kontenera).
     *
     * @return array<string, string>
     */
    private function baseVersions(): array
    {
        try {
            $values = explode(' ', trim($this->cli->shell('printf "%s %s %s" "$ARDUINO_VERSION" "$ESP8266_VERSION" "$ESP32_VERSION"')));
        } catch (\RuntimeException) {
            return [];
        }
        [$cli, $esp8266, $esp32] = array_pad($values, 3, '');

        return ['arduino-cli' => $cli, 'esp8266:esp8266' => $esp8266, 'esp32:esp32' => $esp32];
    }
}
