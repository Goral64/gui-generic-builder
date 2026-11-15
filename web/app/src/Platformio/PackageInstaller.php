<?php

/**
 * GUI-Generic Builder
 * PackageInstaller.php — pakiety PlatformIO (platformy, toolchainy, rdzenie) dla platformio.ini źródeł trybów
 *
 * Pierwsza kompilacja z nową wersją platformy pobiera kilkaset MB — robimy to zawczasu, po zmianie platformio.ini
 * w źródłach, żeby zamówienie nie czekało. Instalacja idzie na kopii samego platformio.ini w katalogu tymczasowym
 * kontenera: klony źródeł zostają nietknięte, a extra_scripts firmware się nie wykonują (pio pkg install nie uruchamia
 * kompilacji). Pakiety trafiają na wolumen platformio_data (/root/.platformio).
 *
 * @author Goral64
 */

namespace App\Platformio;

use App\Arduino\PlatformioSources;
use App\State\StateStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function array_filter;
use function array_keys;
use function array_unique;
use function array_values;
use function date;
use function escapeshellarg;
use function file_get_contents;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function preg_match;
use function preg_split;
use function sha1;
use function trim;

final class PackageInstaller
{
    /** Stan w app_state: katalog źródeł => wynik ostatniej instalacji */
    public const STATE = 'platformio.packages';

    /** Stan w app_state: zainstalowane platformy (nazwa => wersja) */
    public const PLATFORMS = 'platformio.platforms';

    /** Stan w app_state: wersja PlatformIO Core w kontenerze platformio (nagłówek strony trybu z PlatformIO) */
    public const CORE = 'platformio.core';

    /** Stan w app_state: wersje rdzeni Arduino w pakietach PlatformIO (esp8266, esp32 => lista wersji) */
    public const FRAMEWORKS = 'platformio.frameworks';

    /** Pakiety z rdzeniem Arduino: układ => nazwa pakietu PlatformIO */
    private const FRAMEWORK_PACKAGES = [
        'esp8266' => 'framework-arduinoespressif8266',
        'esp32' => 'framework-arduinoespressif32',
    ];

    /** Pobranie toolchainów przy pierwszej instalacji trwa minuty */
    private const TIMEOUT = 1800;

    public function __construct(
        private readonly PlatformioCli $cli,
        private readonly StateStore $state,
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    /**
     * Instaluje pakiety dla źródeł, których platformio.ini zmienił się od ostatniej udanej instalacji
     * (wszystkich przy $force). Ten sam plik w kilku trybach instaluje się raz.
     *
     * @return array<string, array{hash: string, status: string, at: string, message: string}> wyniki tego uruchomienia
     */
    public function install(bool $force = false): array
    {
        $state = $this->known();
        $done = [];
        $results = [];
        foreach (array_keys(PlatformioSources::SOURCES) as $source) {
            $file = $this->dataDir . '/github/' . $source . '/platformio.ini';
            if (!is_file($file)) {
                continue;
            }
            $hash = sha1((string) file_get_contents($file));
            $previous = $state[$source] ?? null;
            if (!$force && $previous !== null && $previous['hash'] === $hash && $previous['status'] === 'ok') {
                continue;
            }
            if (isset($done[$hash])) {
                $result = ['hash' => $hash] + $done[$hash];
            } else {
                $result = ['hash' => $hash] + $this->run($file);
                $done[$hash] = $result;
            }
            $state[$source] = $result;
            $results[$source] = $result;
        }
        if ($results !== []) {
            $this->state->put(self::STATE, $state);
            $this->state->put(self::PLATFORMS, $this->readPlatforms());
        }
        // Wersje rdzeni Arduino z pakietów — po instalacji albo gdy jeszcze ich nie zapisano
        if ($results !== [] || $this->state->get(self::FRAMEWORKS) === null) {
            $this->state->put(self::FRAMEWORKS, $this->readFrameworks());
        }
        // Wersja PlatformIO zmienia się tylko z obrazem kontenera — odczyt po instalacji albo gdy jej brak
        if ($results !== [] || $this->coreVersion() === '') {
            $this->state->put(self::CORE, ['version' => $this->readCoreVersion()]);
        }

        return $results;
    }

    /**
     * Zapamiętane wyniki (bez wywołań PlatformIO).
     *
     * @return array<string, array{hash: string, status: string, at: string, message: string}>
     */
    public function known(): array
    {
        $known = [];
        foreach ($this->state->get(self::STATE) ?? [] as $source => $entry) {
            if (!is_string($source) || !is_array($entry)) {
                continue;
            }
            $known[$source] = [
                'hash' => is_string($entry['hash'] ?? null) ? $entry['hash'] : '',
                'status' => is_string($entry['status'] ?? null) ? $entry['status'] : '',
                'at' => is_string($entry['at'] ?? null) ? $entry['at'] : '',
                'message' => is_string($entry['message'] ?? null) ? $entry['message'] : '',
            ];
        }

        return $known;
    }

    /**
     * @return array{status: string, at: string, message: string}
     */
    private function run(string $file): array
    {
        $command = 'set -e; D=$(mktemp -d); trap \'rm -rf "$D"\' EXIT; cp ' . escapeshellarg($file) . ' "$D/"; cd "$D"; pio pkg install --silent 2>&1';
        try {
            $output = trim($this->cli->shell($command, self::TIMEOUT));

            return ['status' => 'ok', 'at' => date('Y-m-d H:i:s'), 'message' => $output];
        } catch (\RuntimeException $e) {
            return ['status' => 'error', 'at' => date('Y-m-d H:i:s'), 'message' => $e->getMessage()];
        }
    }

    /**
     * Zapamiętane platformy z ostatniej instalacji (bez wywołań PlatformIO).
     *
     * @return array<string, list<string>> nazwa => wersje
     */
    public function platforms(): array
    {
        $platforms = [];
        foreach ($this->state->get(self::PLATFORMS) ?? [] as $name => $versions) {
            if (is_string($name) && is_array($versions)) {
                $platforms[$name] = array_values(array_filter($versions, 'is_string'));
            }
        }

        return $platforms;
    }

    /**
     * Zapamiętane wersje rdzeni Arduino używanych przez PlatformIO (bez wywołań PlatformIO) — odpowiednik
     * „Board ESP8266” i „Board ESP32” z arduino-cli. Kilka wersji, gdy tryby wskazują różne platformy.
     *
     * @return array{esp8266: list<string>, esp32: list<string>}
     */
    public function frameworkVersions(): array
    {
        $state = $this->state->get(self::FRAMEWORKS) ?? [];
        $versions = ['esp8266' => [], 'esp32' => []];
        foreach (array_keys($versions) as $soc) {
            $list = $state[$soc] ?? [];
            $versions[$soc] = array_values(array_filter(is_array($list) ? $list : [], 'is_string'));
        }

        return $versions;
    }

    /**
     * Wersja rdzenia Arduino z wersji pakietu PlatformIO: rdzeń ESP8266 zapisany jest jako 3.30102.0 (= 3.1.2),
     * rdzeń ESP32 wprost (3.3.12).
     */
    public static function coreFromPackage(string $version): string
    {
        if (preg_match('/^(\d+)\.\1(\d{2})(\d{2})\.\d+$/', $version, $match) === 1) {
            return $match[1] . '.' . (int) $match[2] . '.' . (int) $match[3];
        }

        return $version;
    }

    /**
     * Wersje rdzeni Arduino z zainstalowanych pakietów (package.json); puste listy, gdy nie da się odczytać.
     *
     * @return array{esp8266: list<string>, esp32: list<string>}
     */
    private function readFrameworks(): array
    {
        $versions = ['esp8266' => [], 'esp32' => []];
        foreach (self::FRAMEWORK_PACKAGES as $soc => $package) {
            // Kolejne wersje tego samego pakietu PlatformIO trzyma w katalogach <pakiet>@<wersja>
            $command = 'cd "${PLATFORMIO_CORE_DIR:-$HOME/.platformio}/packages" 2>/dev/null && for d in ' . $package . ' ' . $package
                . '@*; do [ -f "$d/package.json" ] && sed -n \'s/.*"version": *"\([^"]*\)".*/\1/p\' "$d/package.json" | head -1; done; true';
            try {
                $output = $this->cli->shell($command);
            } catch (\RuntimeException) {
                continue;
            }
            foreach (preg_split('/\R/', trim($output)) ?: [] as $line) {
                if (preg_match('/^\d+\.\d+[\w.+-]*$/', trim($line)) === 1) {
                    $versions[$soc][] = self::coreFromPackage(trim($line));
                }
            }
            $versions[$soc] = array_values(array_unique($versions[$soc]));
        }

        return $versions;
    }

    /**
     * Zapamiętana wersja PlatformIO Core (bez wywołań PlatformIO); '' gdy nieznana.
     */
    public function coreVersion(): string
    {
        $version = $this->state->get(self::CORE)['version'] ?? null;

        return is_string($version) ? $version : '';
    }

    /**
     * Wersja PlatformIO Core z „pio --version” („PlatformIO Core, version 6.2.0”); '' gdy nie da się odczytać.
     */
    private function readCoreVersion(): string
    {
        try {
            $output = $this->cli->shell('pio --version');
        } catch (\RuntimeException) {
            return '';
        }

        return preg_match('/version\s+(\S+)/', $output, $match) === 1 ? $match[1] : '';
    }

    /**
     * Zainstalowane platformy (nazwa => lista wersji); pusta, gdy nie da się odczytać.
     *
     * @return array<string, list<string>>
     */
    private function readPlatforms(): array
    {
        try {
            $list = json_decode($this->cli->shell('pio platform list --json-output'), true);
        } catch (\RuntimeException) {
            return [];
        }
        $platforms = [];
        foreach (is_array($list) ? $list : [] as $platform) {
            if (is_array($platform) && is_string($platform['name'] ?? null) && is_string($platform['version'] ?? null)) {
                $platforms[$platform['name']][] = $platform['version'];
            }
        }

        return $platforms;
    }
}
