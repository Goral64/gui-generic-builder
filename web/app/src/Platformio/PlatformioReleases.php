<?php

/**
 * GUI-Generic Builder
 * PlatformioReleases.php — najnowsze wersje PlatformIO Core (PyPI) i platformy pioarduino (GitHub) do panelu Rdzenie
 * Tylko informacja: wersje platform wybiera platformio.ini źródeł, wersję PlatformIO Core — obraz kontenera.
 * Odczyt z sieci w zadaniu make_cores; panel czyta zapis z bazy.
 * @author Goral64
 */

namespace App\Platformio;

use App\Settings\SettingsProvider;
use App\State\StateStore;

use function file_get_contents;
use function is_array;
use function is_string;
use function json_decode;
use function stream_context_create;

final class PlatformioReleases
{
    /** Stan w app_state: najnowsze wersje (core, esp32) */
    public const STATE = 'platformio.latest';

    private const PYPI_URL = 'https://pypi.org/pypi/platformio/json';

    private const PIOARDUINO_URL = 'https://api.github.com/repos/pioarduino/platform-espressif32/releases/latest';

    public function __construct(
        private readonly SettingsProvider $settings,
        private readonly StateStore $state,
    ) {}

    /**
     * Pobiera najnowsze wersje i zapisuje je w bazie; niedostępne źródło zostawia poprzedni odczyt.
     *
     * @return array{core: string, esp32: string}
     */
    public function refresh(): array
    {
        $latest = $this->latest();
        $pypi = $this->json(self::PYPI_URL, "User-Agent: GUI-Generic-Builder\r\n");
        $core = is_array($pypi['info'] ?? null) ? ($pypi['info']['version'] ?? null) : null;
        if (is_string($core)) {
            $latest['core'] = $core;
        }
        $headers = "User-Agent: GUI-Generic-Builder\r\nAccept: application/vnd.github+json\r\n";
        $token = $this->settings->get('github.token');
        if ($token !== '') {
            $headers .= "Authorization: token {$token}\r\n";
        }
        $tag = $this->json(self::PIOARDUINO_URL, $headers)['tag_name'] ?? null;
        if (is_string($tag)) {
            $latest['esp32'] = $tag;
        }
        $this->state->put(self::STATE, $latest);

        return $latest;
    }

    /**
     * Zapamiętane najnowsze wersje (bez sieci); '' — nieznana.
     *
     * @return array{core: string, esp32: string}
     */
    public function latest(): array
    {
        $data = $this->state->get(self::STATE) ?? [];

        return [
            'core' => is_string($data['core'] ?? null) ? $data['core'] : '',
            'esp32' => is_string($data['esp32'] ?? null) ? $data['esp32'] : '',
        ];
    }

    /**
     * @return array<mixed>
     */
    private function json(string $url, string $headers): array
    {
        $response = @file_get_contents($url, false, stream_context_create(['http' => ['header' => $headers, 'timeout' => 20]]));
        $data = is_string($response) ? json_decode($response, true) : null;

        return is_array($data) ? $data : [];
    }
}
