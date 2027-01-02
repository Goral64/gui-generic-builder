<?php

/**
 * GUI-Generic Builder
 * DeviceAccessProbe.php — pytanie o aktualizację zadane publicznemu adresowi buildera tak, jak robi to urządzenie
 * ESP8266 i Stage2 łączą się po http i nie obsługują przekierowań, ESP32 po https bez sprawdzania certyfikatu.
 * @author Goral64
 */

namespace App\Monitoring;

use function error_clear_last;
use function error_get_last;
use function file_get_contents;
use function http_clear_last_response_headers;
use function http_get_last_response_headers;
use function in_array;
use function preg_match;
use function preg_replace;
use function stream_context_create;
use function trim;

class DeviceAccessProbe
{
    /** Zamówienie, którego nie ma — poprawna odpowiedź to UNKNOWN; DeviceRequestLog pomija ten hash */
    public const HASH = '00000000000000000000000000000000';

    private const TIMEOUT = 5;

    /**
     * Opis problemu albo null, gdy urządzenie dostałoby odpowiedź.
     */
    public function problem(string $scheme, string $host): ?string
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => self::TIMEOUT,
                'follow_location' => 0,
                'ignore_errors' => true,
                'header' => "Connection: close\r\n",
                'user_agent' => 'ESPUpdater/1.0',
            ],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        error_clear_last();
        http_clear_last_response_headers();
        $body = @file_get_contents("{$scheme}://{$host}/?firmware=" . self::HASH . '&ver=test', false, $context);
        if ($body === false) {
            // Sama przyczyna, bez nazwy funkcji i adresu
            return 'brak połączenia: ' . trim((string) preg_replace('/^.*: /', '', error_get_last()['message'] ?? 'nieznany błąd'));
        }

        return self::verify(http_get_last_response_headers()[0] ?? '', $body);
    }

    public static function verify(string $statusLine, string $body): ?string
    {
        $code = preg_match('#^HTTP/\S+ (\d{3})#', $statusLine, $m) === 1 ? (int) $m[1] : 0;
        if ($code >= 300 && $code < 400) {
            return "przekierowanie (HTTP {$code}) — ESP8266 go nie obsługuje";
        }
        if ($code !== 200) {
            return "odpowiedź HTTP {$code}";
        }

        // NONE — tryb główny bez źródeł (trwa pierwsza synchronizacja)
        return in_array(trim($body), ['UNKNOWN', 'NONE'], true) ? null : 'nieoczekiwana treść odpowiedzi';
    }
}
