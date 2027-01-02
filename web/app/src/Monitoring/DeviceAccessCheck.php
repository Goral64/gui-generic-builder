<?php

/**
 * GUI-Generic Builder
 * DeviceAccessCheck.php — czy urządzenia mogą pytać o aktualizacje pod publicznym adresem (http: ESP8266, https: ESP32)
 * E-mail do administratora po drugim nieudanym sprawdzeniu z rzędu (restart przy wdrożeniu to nie awaria),
 * przypomnienie raz na dobę i wiadomość, gdy dostęp wróci.
 * @author Goral64
 */

namespace App\Monitoring;

use App\Notification\AdminNotifier;
use App\Settings\SettingsProvider;
use App\State\StateStore;

use function date;
use function implode;
use function is_int;
use function is_string;
use function time;

final class DeviceAccessCheck
{
    public const STATE = 'monitoring.device_access';

    private const SCHEMES = ['http' => 'ESP8266/ESP8285', 'https' => 'ESP32'];
    private const ALARM_AFTER = 2;
    private const REMIND_AFTER = 86400;

    public function __construct(
        private readonly DeviceAccessProbe $probe,
        private readonly StateStore $state,
        private readonly SettingsProvider $settings,
        private readonly AdminNotifier $notifier,
    ) {}

    /**
     * Sprawdza adres i zwraca opis wyniku; null — sprawdzanie wyłączone albo trwa przerwa techniczna.
     *
     * @return array{ok: bool, message: string}|null
     */
    public function run(?int $now = null): ?array
    {
        $now ??= time();
        $host = $this->settings->get('monitoring.device_host');
        if ($host === '' || $this->settings->getBool('builder.maintenance')) {
            return null;
        }

        $problems = [];
        foreach (self::SCHEMES as $scheme => $devices) {
            $problem = $this->probe->problem($scheme, $host);
            if ($problem !== null) {
                $problems[$scheme] = "{$scheme}://{$host}/ ({$devices}): {$problem}";
            }
        }

        $previous = $this->state->get(self::STATE) ?? [];
        // Zmieniony adres — poprzedni stan dotyczył innego serwera
        if (($previous['host'] ?? null) !== $host) {
            $previous = [];
        }
        $notifiedAt = is_int($previous['notifiedAt'] ?? null) ? $previous['notifiedAt'] : null;
        $since = is_int($previous['since'] ?? null) ? $previous['since'] : null;
        $failures = is_int($previous['failures'] ?? null) ? $previous['failures'] : 0;

        if ($problems === []) {
            $message = "{$host}: http i https odpowiadają";
            if ($notifiedAt !== null) {
                $sent = $this->notifier->notify(
                    'Urządzenia znowu mogą sprawdzać aktualizacje',
                    $message . ($since !== null ? "\nProblem trwał od " . date('Y-m-d H:i', $since) . '.' : ''),
                );
                // Nieudana wysyłka — ponowienie przy następnym sprawdzeniu
                $notifiedAt = $sent || !$this->notifier->isEnabled() ? null : $notifiedAt;
            }
            $since = $notifiedAt === null ? null : $since;
            $failures = 0;
        } else {
            $message = implode("\n", $problems);
            $since = $failures === 0 ? $now : ($since ?? $now);
            $failures++;
            if ($failures >= self::ALARM_AFTER && ($notifiedAt === null || $now - $notifiedAt >= self::REMIND_AFTER)) {
                $hint = isset($problems['http'], $problems['https'])
                    ? "Nie działa ani http, ani https. Jeśli strona otwiera się z zewnątrz, serwer nie ma dostępu do własnego adresu publicznego."
                    : 'Sprawdź przekazywanie portów 80 i 443 oraz ustawienia serwera pośredniczącego. Port 80 musi odpowiadać bez przekierowania na https.';
                if ($this->notifier->notify(
                    'Urządzenia nie mogą sprawdzić aktualizacji',
                    "{$message}\n\nOd: " . date('Y-m-d H:i', $since) . "\n{$hint}",
                )) {
                    $notifiedAt = $now;
                }
            }
        }

        $this->state->put(self::STATE, [
            'host' => $host,
            'ok' => $problems === [],
            'message' => $message,
            'checkedAt' => $now,
            'since' => $since,
            'failures' => $failures,
            'notifiedAt' => $notifiedAt,
        ]);

        return ['ok' => $problems === [], 'message' => $message];
    }

    /**
     * Ostatni wynik dla panelu; null — sprawdzanie wyłączone albo jeszcze nie wykonane dla tego adresu.
     *
     * @return array{ok: bool, message: string, checkedAt: int, since: int|null}|null
     */
    public function last(): ?array
    {
        $state = $this->state->get(self::STATE);
        $host = $this->settings->get('monitoring.device_host');
        if ($state === null || $host === '' || ($state['host'] ?? null) !== $host
            || !is_string($state['message'] ?? null) || !is_int($state['checkedAt'] ?? null)) {
            return null;
        }

        return [
            'ok' => ($state['ok'] ?? false) === true,
            'message' => $state['message'],
            'checkedAt' => $state['checkedAt'],
            'since' => is_int($state['since'] ?? null) ? $state['since'] : null,
        ];
    }
}
