<?php

/**
 * GUI-Generic Builder
 * CatalogBuilder.php — listy rdzeni i płytek w formacie używanym przez arduino_cli\Core i arduino_cli\Board
 * (dawniej generowane przez makeCores.sh i makeBoards.sh jako pliki PHP)
 * @author Goral64
 */

namespace App\Arduino;

use App\Firmware\PartitionTable;

use function explode;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function preg_split;
use function str_contains;

final class CatalogBuilder
{
    /**
     * Płytki udostępniane w builderze (lista z makeBoards.sh).
     */
    /**
     * Właściwości płytki zapisywane w katalogu (z `board details`): układ i adres bootloadera przy sklejaniu merged.bin.
     */
    private const BUILD_PROPERTIES = ['build.mcu' => 'mcu', 'build.bootloader_addr' => 'bootloader_addr'];

    /**
     * @param array<mixed> $coreList wynik `arduino-cli core list --format json`
     * @param array<string, list<string>> $releases wydania rdzeni wg identyfikatora (np. esp32:esp32) z `core search --all`
     * @param list<string> $cliReleases wydania programu arduino-cli (GitHub)
     * @param array<string, string> $base wersje bazowe z obrazu (.env) wg identyfikatora (esp32:esp32, arduino-cli)
     * @return array<string, array{id: string, installed: string, latest: string, available: list<string>, base: string}>
     */
    public function cores(array $coreList, string $arduinoVersion, array $releases = [], array $cliReleases = [], array $base = []): array
    {
        $cores = [];
        $platforms = $coreList['platforms'] ?? [];
        foreach (is_array($platforms) ? $platforms : [] as $platform) {
            if (!is_array($platform) || !is_string($platform['id'] ?? null) || !str_contains($platform['id'], 'esp')) {
                continue;
            }
            $installed = is_string($platform['installed_version'] ?? null) ? $platform['installed_version'] : '';
            $latest = is_string($platform['latest_version'] ?? null) ? $platform['latest_version'] : $installed;
            $platformReleases = is_array($platform['releases'] ?? null) ? $platform['releases'] : [];
            $release = is_array($platformReleases[$installed] ?? null) ? $platformReleases[$installed] : [];
            $name = is_string($release['name'] ?? null) ? $release['name'] : $platform['id'];
            $known = $releases[$platform['id']] ?? [$installed, $latest];
            $cores[$name] = [
                'id' => $platform['id'],
                'installed' => $installed,
                'latest' => CoreVersions::latest($known) ?: $latest,
                'available' => CoreVersions::selectable($known, $installed, $base[$platform['id']] ?? ''),
                'base' => $base[$platform['id']] ?? '',
            ];
        }
        $cores['arduino'] = [
            'id' => 'arduino-cli',
            'installed' => $arduinoVersion,
            'latest' => CoreVersions::latest($cliReleases) ?: $arduinoVersion,
            'available' => CoreVersions::selectable($cliReleases, $arduinoVersion, $base['arduino-cli'] ?? ''),
            'base' => $base['arduino-cli'] ?? '',
        ];

        return $cores;
    }

    /**
     * Szczegóły płytki bez pełnej listy właściwości (kilkaset wpisów) — z niej tylko układ i adres bootloadera.
     *
     * @param array<mixed> $details wynik `arduino-cli board details --format json`
     * @return array<mixed>
     */
    public function boardDetails(array $details): array
    {
        $properties = is_array($details['build_properties'] ?? null) ? $details['build_properties'] : [];
        unset($details['build_properties']);
        foreach ($properties as $property) {
            if (!is_string($property) || !str_contains($property, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $property, 2);
            if (isset(self::BUILD_PROPERTIES[$key])) {
                $details[self::BUILD_PROPERTIES[$key]] = $value;
            }
        }

        return $details;
    }

    /**
     * Tabele partycji schematów płytki: rozmiar pamięci, OTA i największa partycja aplikacji. Rdzeń nie wiąże schematu
     * z rozmiarem pamięci — bez tego obraz miałby w nagłówku domyślne 4 MB, a bootloader odrzuciłby tabelę sięgającą
     * dalej.
     *
     * @param string $output wynik skryptu: „== <schemat>”, a pod nim treść jego pliku CSV
     * @return array<string, array{flash: int, ota: bool, app: int, layout: string}> schemat => tabela
     */
    public function partitions(string $output): array
    {
        $result = [];
        $scheme = null;
        $csv = '';
        foreach ([...(preg_split('/\R/', $output) ?: []), '== '] as $line) {
            if (preg_match('/^== (\S*)$/', $line, $match) === 1) {
                $table = $scheme !== null ? PartitionTable::fromCsv($csv) : null;
                if ($scheme !== null && $table !== null) {
                    $result[$scheme] = $table->toArray();
                }
                $scheme = $match[1];
                $csv = '';
                continue;
            }
            $csv .= $line . "\n";
        }

        return $result;
    }
}
