<?php

/**
 * GUI-Generic Builder
 * AdminNotifier.php — powiadomienia administracyjne na adresy z ustawienia mail.admin
 * Puste mail.admin = brak wysyłki. Transport powstaje z bieżącego mail.dsn przy każdej wysyłce —
 * powiadomienie o zmianie serwera poczty wychodzi już przez nowy serwer.
 * @author Goral64
 */

namespace App\Notification;

use App\Settings\SettingsProvider;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mime\Email;

use function array_filter;
use function array_map;
use function array_values;
use function explode;
use function trim;

final class AdminNotifier
{
    public function __construct(
        private readonly MailTransportFactory $transports,
        private readonly SettingsProvider $settings,
        private readonly MailSubject $subjects,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $this->settings->get('mail.admin')))));
    }

    public function isEnabled(): bool
    {
        return $this->recipients() !== [] && $this->settings->get('mail.from') !== '';
    }

    /**
     * Wysyła powiadomienie. Błąd wysyłki jest logowany i nie przerywa działania wywołującego.
     */
    public function notify(string $subject, string $body): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }
        $email = (new Email())
            ->from($this->settings->get('mail.from'))
            ->to(...$this->recipients())
            ->subject($this->subjects->with($subject))
            ->text($body);
        try {
            $this->transports->fromDsn($this->settings->get('mail.dsn'))->send($email);
        } catch (\Throwable $e) {
            $this->logger->error('Powiadomienie administracyjne nie zostało wysłane: {message}', ['message' => $e->getMessage()]);

            return false;
        }

        return true;
    }
}
