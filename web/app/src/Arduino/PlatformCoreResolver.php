<?php

/**
 * GUI-Generic Builder
 * PlatformCoreResolver.php — wersja rdzenia Arduino ESP8266 dla platformy PlatformIO z platformio.ini
 *
 * platformio.ini deklaruje platformę (espressif8266@^4.2.1), a ta w swoim platform.json pakiet
 * framework-arduinoespressif8266 w wersji ~3.30102.0 — zakodowany rdzeń Arduino 3.1.2 (3.<mm><nn><pp>.0).
 * Wynik trafia do app_state (odświeża go zadanie make_cores), żeby panel nie pobierał niczego z sieci.
 *
 * @author Goral64
 */

namespace App\Arduino;

use App\State\StateStore;

use function file_get_contents;
use function intdiv;
use function is_array;
use function is_string;
use function json_decode;
use function ltrim;
use function sprintf;
use function preg_match;
use function stream_context_create;

final class PlatformCoreResolver
{
    /** Zapamiętane wyniki: deklaracja z platformio.ini => wersja rdzenia */
    public const STATE = 'arduino.platform_cores';

    private const PLATFORM_JSON = 'https://raw.githubusercontent.com/platformio/platform-espressif8266/%s/platform.json';

    private const LATEST_RELEASE = 'https://api.github.com/repos/platformio/platform-espressif8266/releases/latest';

    public function __construct(
        private readonly StateStore $state,
    ) {}

    /**
     * Zapamiętane wersje rdzeni dla deklaracji platform (bez sieci).
     *
     * @return array<string, string>
     */
    public function known(): array
    {
        $known = [];
        foreach ($this->state->get(self::STATE) ?? [] as $platform => $core) {
            if (is_string($platform) && is_string($core)) {
                $known[$platform] = $core;
            }
        }

        return $known;
    }

    /**
     * Uzupełnia zapamiętane wyniki o podane deklaracje (pobiera platform.json). Zwraca komplet.
     *
     * @param list<string> $platforms deklaracje z platformio.ini, np. espressif8266@^4.2.1
     *
     * @return array<string, string>
     */
    public function refresh(array $platforms): array
    {
        $known = $this->known();
        $changed = false;
        foreach ($platforms as $platform) {
            if ($platform === '' || isset($known[$platform])) {
                continue;
            }
            $core = $this->fetch($platform);
            if ($core !== '') {
                $known[$platform] = $core;
                $changed = true;
            }
        }
        if ($changed) {
            $this->state->put(self::STATE, $known);
        }

        return $known;
    }

    /**
     * Wersja rdzenia dla deklaracji platformy; '' gdy nie da się ustalić (inna platforma, brak sieci).
     */
    public function fetch(string $platform): string
    {
        if (preg_match('/^espressif8266(?:@(.+))?$/', $platform, $m) !== 1) {
            return '';
        }
        $tag = ($m[1] ?? '') !== '' ? 'v' . ltrim($m[1], '^~=v ') : $this->latestTag();
        if ($tag === '') {
            return '';
        }
        $packages = $this->json(sprintf(self::PLATFORM_JSON, $tag))['packages'] ?? null;
        $framework = is_array($packages) ? ($packages['framework-arduinoespressif8266'] ?? null) : null;
        $version = is_array($framework) ? ($framework['version'] ?? null) : null;

        return is_string($version) ? self::coreFromPackage($version) : '';
    }

    /**
     * ~3.30102.0 → 3.1.2 (środkowy człon: <major><minor><patch> po dwie cyfry).
     */
    public static function coreFromPackage(string $version): string
    {
        if (preg_match('/^[~^=]?\d+\.(\d{5,6})\./', $version, $m) !== 1) {
            return '';
        }
        $code = (int) $m[1];

        return intdiv($code, 10000) . '.' . intdiv($code % 10000, 100) . '.' . $code % 100;
    }

    private function latestTag(): string
    {
        $tag = $this->json(self::LATEST_RELEASE)['tag_name'] ?? null;

        return is_string($tag) ? $tag : '';
    }

    /**
     * @return array<mixed>
     */
    private function json(string $url): array
    {
        $context = stream_context_create(['http' => ['header' => "User-Agent: GUI-Generic-Builder\r\n", 'timeout' => 20]]);
        $response = @file_get_contents($url, false, $context);
        $data = is_string($response) ? json_decode($response, true) : null;

        return is_array($data) ? $data : [];
    }
}
