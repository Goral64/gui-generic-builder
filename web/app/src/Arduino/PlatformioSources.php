<?php

/**
 * GUI-Generic Builder
 * PlatformioSources.php — wersje platform zadeklarowane w platformio.ini repozytoriów GUI-Generic
 *
 * Repozytorium buduje się w PlatformIO, a builder kompiluje przez arduino-cli — te informacje służą do porównania,
 * czy zainstalowany rdzeń odpowiada temu, czego używa repozytorium.
 * ESP32: pakiet pioarduino, którego nazwa wydania koduje wersję rdzenia Arduino (55.03.37 → 3.3.7, 55.03.312 → 3.3.12:
 * po kropce numer główny, dalej pierwsza cyfra to podrzędny, reszta to poprawka).
 * ESP8266: wersja platformy PlatformIO (espressif8266@^4.2.1) — wersję rdzenia ma jej platform.json
 * (pakiet framework-arduinoespressif8266), odczytuje ją PlatformCoreResolver.
 *
 * @author Goral64
 */

namespace App\Arduino;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function array_keys;
use function file_exists;
use function file_get_contents;
use function is_dir;
use function preg_match;
use function preg_match_all;
use function str_contains;
use function substr;
use function trim;

final class PlatformioSources
{
    /** Katalog źródeł => nazwa w panelu */
    public const SOURCES = [
        'gg' => 'główne',
        'gg-test' => '/test',
        'gg-fork' => 'fork',
        'gg-fork-test' => 'fork /test',
    ];

    public function __construct(
        private readonly PlatformCoreResolver $resolver,
        #[Autowire('%app.data_dir%')]
        private readonly string $dataDir,
    ) {}

    /**
     * Deklaracje z platformio.ini każdego pobranego repozytorium.
     *
     * @return array<string, array{label: string, esp8266: string, esp8266core: string, esp32: string, esp32core: string}>
     */
    public function all(): array
    {
        $known = $this->resolver->known();
        $sources = [];
        foreach (self::SOURCES as $name => $label) {
            $dir = $this->dataDir . '/github/' . $name;
            if (!is_dir($dir)) {
                continue;
            }
            $source = ['label' => $label] + $this->read($dir . '/platformio.ini');
            $source['esp8266core'] = $known[$source['esp8266']] ?? '';
            $sources[$name] = $source;
        }

        return $sources;
    }

    /**
     * Deklaracje platform ESP8266 ze wszystkich repozytoriów (do odświeżenia wersji rdzeni).
     *
     * @return list<string>
     */
    public function esp8266Platforms(): array
    {
        $platforms = [];
        foreach ($this->all() as $source) {
            if ($source['esp8266'] !== '') {
                $platforms[$source['esp8266']] = true;
            }
        }

        return array_keys($platforms);
    }

    /**
     * @return array{esp8266: string, esp32: string, esp32core: string}
     */
    public function read(string $file): array
    {
        $result = ['esp8266' => '', 'esp32' => '', 'esp32core' => ''];
        if (!file_exists($file)) {
            return $result;
        }
        $content = (string) file_get_contents($file);
        // Tylko wiersze „platform = …” spoza komentarzy (; na początku)
        preg_match_all('/^\s*platform\s*=\s*(\S+)/m', $content, $matches);
        foreach ($matches[1] as $platform) {
            $platform = trim($platform);
            if (str_contains($platform, 'espressif8266') && $result['esp8266'] === '') {
                $result['esp8266'] = $platform;
            }
            if (str_contains($platform, 'espressif32') && $result['esp32'] === '') {
                $result['esp32'] = $platform;
                $result['esp32core'] = self::coreFromPioarduino($platform);
            }
        }

        return $result;
    }

    /**
     * Wydanie platformy pioarduino z adresu (…/releases/download/55.03.312/… → 55.03.312); '' gdy nieznane.
     */
    public static function pioarduinoRelease(string $platform): string
    {
        return preg_match('#/download/(\d+\.\d+\.\d+(?:-\d+)?)/#', $platform, $m) === 1 ? $m[1] : '';
    }

    /**
     * Wersja rdzenia Arduino z nazwy wydania pioarduino (…/releases/download/55.03.37/… → 3.3.7); '' gdy nieznana.
     */
    public static function coreFromPioarduino(string $platform): string
    {
        if (preg_match('#/download/(\d+)\.(\d+)\.(\d+)(?:-\d+)?/#', $platform, $m) !== 1) {
            return '';
        }
        $major = (int) $m[2];
        $rest = $m[3];

        return $major . '.' . substr($rest, 0, 1) . '.' . substr($rest, 1);
    }
}
