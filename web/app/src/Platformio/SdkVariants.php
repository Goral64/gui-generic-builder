<?php

/**
 * GUI-Generic Builder
 * SdkVariants.php — warianty bibliotek ESP-IDF dla środowisk firmware z custom_sdkconfig
 *
 * Środowisko firmware z custom_sdkconfig (np. mniejsze bufory TLS dla ESP32-S2) wymaga bibliotek ESP-IDF
 * skompilowanych z tymi ustawieniami. Buduje je raz na zmianę ustawień pomocnik platformio/scripts/ggb_sdk.py
 * w kontenerze platformio (uruchamiany w tle przez zadanie platformio_packages — przebudowa trwa minuty) do
 * <katalog danych>/sdk/<klucz>. Zamówienie przez PlatformIO dostaje katalog pakietów wariantu (ggb_env.py --sdk),
 * a przez arduino-cli — compiler.sdk.path = katalog układu w bibliotekach wariantu, o ile wersja ESP-IDF zgadza się
 * z rdzeniem arduino-cli (sprawdza skrypt kompilacji). Bez gotowego wariantu zamówienie kompiluje się jak dotąd.
 *
 * @author Goral64
 */

namespace App\Platformio;

use App\Arduino\PlatformioSources;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function array_keys;
use function basename;
use function escapeshellarg;
use function file_get_contents;
use function implode;
use function is_array;
use function is_bool;
use function is_dir;
use function is_file;
use function is_int;
use function is_string;
use function json_decode;
use function preg_match;
use function sha1;

final class SdkVariants
{
    /** Katalog wariantów w katalogu danych */
    public const DIR = 'sdk';

    /** Pakiet bibliotek ESP-IDF rdzenia Arduino w PlatformIO */
    private const LIBS_PACKAGE = 'framework-arduinoespressif32-libs';

    public function __construct(
        private readonly PlatformioCli $cli,
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    /**
     * Uruchamia w tle (docker exec -d) przegląd źródeł i przebudowę brakujących wariantów; pomocnik pilnuje,
     * żeby naraz trwała jedna przebudowa (kolejne uruchomienie kończy się od razu).
     */
    public function start(): void
    {
        $sources = [];
        foreach (array_keys(PlatformioSources::SOURCES) as $source) {
            $sources[] = '--source ' . escapeshellarg($source . '=' . $this->dataDir . '/github/' . $source);
        }
        $root = $this->dataDir . '/' . self::DIR;
        $this->cli->detached('python3 ' . PioBuildScript::SDK_HELPER . ' sync --root ' . escapeshellarg($root) . ' '
            . implode(' ', $sources) . ' > ' . escapeshellarg($root . '.log') . ' 2>&1');
    }

    /**
     * Stan z <katalog danych>/sdk/status.json dla panelu.
     *
     * @return array{running: bool, at: string, sources: array<string, array<string, array{key: string, chip: string, status: string, at: string, message: string, size_mb: int}>>}
     */
    public function status(): array
    {
        return self::read($this->dataDir);
    }

    /**
     * @param array<string, string>|null $hashes skróty platformio.ini źródeł z chwili przeglądu (wynik)
     * @param-out array<string, string> $hashes
     *
     * @return array{running: bool, at: string, sources: array<string, array<string, array{key: string, chip: string, status: string, at: string, message: string, size_mb: int}>>}
     */
    private static function read(string $dataDir, ?array &$hashes = null): array
    {
        $hashes = [];
        $file = $dataDir . '/' . self::DIR . '/status.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $status = ['running' => false, 'at' => '', 'sources' => []];
        if (!is_array($data)) {
            return $status;
        }
        $status['running'] = is_bool($data['running'] ?? null) && $data['running'];
        $status['at'] = is_string($data['at'] ?? null) ? $data['at'] : '';
        foreach (is_array($data['sources'] ?? null) ? $data['sources'] : [] as $source => $entry) {
            if (!is_string($source) || !is_array($entry)) {
                continue;
            }
            $hashes[$source] = is_string($entry['ini_sha1'] ?? null) ? $entry['ini_sha1'] : '';
            $status['sources'][$source] = [];
            foreach (is_array($entry['environments'] ?? null) ? $entry['environments'] : [] as $env => $result) {
                if (!is_string($env) || !is_array($result)) {
                    continue;
                }
                $text = static fn(string $key): string => is_string($result[$key] ?? null) ? $result[$key] : '';
                $status['sources'][$source][$env] = [
                    'key' => $text('key'),
                    'chip' => $text('chip'),
                    'status' => $text('status'),
                    'at' => $text('at'),
                    'message' => $text('message'),
                    'size_mb' => is_int($result['size_mb'] ?? null) ? $result['size_mb'] : 0,
                ];
            }
        }

        return $status;
    }

    /**
     * Biblioteki gotowego wariantu dla zamówienia arduino-cli: katalog układu (compiler.sdk.path) i układ;
     * null, gdy środowisko nie ma wariantu, wariant jest niegotowy albo nieaktualny (platformio.ini źródeł zmienił
     * się od przeglądu), albo jego flag nie da się użyć w arduino-cli.
     *
     * @return array{path: string, chip: string}|null
     */
    public static function arduinoLibraries(string $dataDir, string $sourceDir, string $environment, string $platformioIni): ?array
    {
        $status = self::read($dataDir, $hashes);
        $source = basename($sourceDir);
        $result = $status['sources'][$source][$environment] ?? null;
        if ($result === null || $result['status'] !== 'ok' || ($hashes[$source] ?? '') !== sha1($platformioIni)) {
            return null;
        }
        if (preg_match('/^[0-9a-f]{16}$/', $result['key']) !== 1 || preg_match('/^esp32\w*$/', $result['chip']) !== 1) {
            return null;
        }
        $variant = $dataDir . '/' . self::DIR . '/' . $result['key'];
        $description = is_file($variant . '/ggb-variant.json') ? json_decode((string) file_get_contents($variant . '/ggb-variant.json'), true) : null;
        if (!is_array($description) || ($description['arduino_cli'] ?? false) !== true) {
            return null;
        }
        $path = $variant . '/packages/' . self::LIBS_PACKAGE . '/' . $result['chip'];

        return is_dir($path) ? ['path' => $path, 'chip' => $result['chip']] : null;
    }
}
