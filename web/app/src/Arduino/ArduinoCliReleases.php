<?php

/**
 * GUI-Generic Builder
 * ArduinoCliReleases.php — wydania programu arduino-cli z GitHuba (do wyboru wersji w panelu)
 * @author Goral64
 */

namespace App\Arduino;

use App\Settings\SettingsProvider;

use function file_get_contents;
use function is_array;
use function is_string;
use function json_decode;
use function stream_context_create;

final class ArduinoCliReleases
{
    private const URL = 'https://api.github.com/repos/arduino/arduino-cli/releases?per_page=50';

    public function __construct(
        private readonly SettingsProvider $settings,
    ) {}

    /**
     * Nazwy wydań (np. v1.5.1) albo [] gdy GitHub jest niedostępny — wtedy panel pokaże tylko zainstalowaną wersję.
     *
     * @return list<string>
     */
    public function fetch(): array
    {
        $headers = "User-Agent: GUI-Generic-Builder\r\nAccept: application/vnd.github+json\r\n";
        $token = $this->settings->get('github.token');
        if ($token !== '') {
            $headers .= "Authorization: token {$token}\r\n";
        }
        $response = @file_get_contents(self::URL, false, stream_context_create(['http' => ['header' => $headers, 'timeout' => 20]]));
        $data = is_string($response) ? json_decode($response, true) : null;
        if (!is_array($data)) {
            return [];
        }

        $releases = [];
        foreach ($data as $release) {
            if (is_array($release) && is_string($release['tag_name'] ?? null) && ($release['prerelease'] ?? false) !== true) {
                $releases[] = $release['tag_name'];
            }
        }

        return $releases;
    }
}
