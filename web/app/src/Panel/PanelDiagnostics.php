<?php

/**
 * GUI-Generic Builder
 * PanelDiagnostics.php — stan aplikacji i testy połączeń dla panelu
 * @author Goral64
 */

namespace App\Panel;

use App\Notification\MailSubject;
use App\Settings\SettingsProvider;
use App\Sources\BuilderFile;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

use function array_filter;
use function array_map;
use function explode;
use function file_get_contents;
use function stream_context_create;
use function trim;
use function array_keys;
use function array_values;
use function implode;
use function preg_replace;

use const BUILDER_JSON;
use const PLATFORMIO;
use const BRANCH;
use const GUI_SOURCE_DIR;
use const GITHUB_TOKEN;

final class PanelDiagnostics
{
    public function __construct(
        private readonly SettingsProvider $settings,
        private readonly MailerInterface $mailer,
        private readonly MailSubject $subjects,
    ) {}

    /**
     * Wysyła wiadomość testową na adresy powiadomień administracyjnych.
     *
     * @return array{ok: bool, message: string}
     */
    public function testMail(): array
    {
        $from = $this->settings->get('mail.from');
        $recipients = array_values(array_filter(array_map(trim(...), explode(',', $this->settings->get('mail.admin')))));
        if ($from === '' || $recipients === []) {
            return ['ok' => false, 'message' => 'Ustaw najpierw nadawcę (mail.from) i odbiorców powiadomień administracyjnych (mail.admin).'];
        }
        $email = (new Email())
            ->from($from)
            ->to(...$recipients)
            ->subject($this->subjects->with('Wiadomość testowa'))
            ->text("Wiadomość testowa z panelu GUI-Generic Builder.\nJeśli ją widzisz, wysyłka poczty działa.");
        try {
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Błąd wysyłki: ' . $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Wysłano na: ' . implode(', ', $recipients)];
    }

    /**
     * Sprawdza dostęp do plików GUI-Generic na GitHubie (z tokenem właściwym dla trybu, jeśli ustawiony).
     *
     * @return array{ok: bool, message: string}
     */
    public function testGithub(): array
    {
        $token = GITHUB_TOKEN;
        $context = $token === '' ? null : stream_context_create([
            'http' => ['header' => "Authorization: token {$token}\r\nUser-Agent: PHP\r\n"],
        ]);

        $results = [];
        // Plik opisu opcji pod nazwą z lokalnych źródeł trybu (builder.yaml albo builder.json)
        $builderName = BuilderFile::nameIn(GUI_SOURCE_DIR);
        $builderUrl = (string) preg_replace('#/builder\.json$#', '/' . $builderName, BUILDER_JSON);
        foreach (['platformio.ini' => PLATFORMIO, $builderName => $builderUrl] as $name => $url) {
            $content = @file_get_contents($url, false, $context);
            $results[$name] = $content !== false && $content !== '';
        }
        $failed = array_keys(array_filter($results, static fn(bool $ok): bool => !$ok));

        return $failed === []
            ? ['ok' => true, 'message' => "Pobrano platformio.ini i {$builderName} z gałęzi " . BRANCH . '.']
            : ['ok' => false, 'message' => 'Nie udało się pobrać: ' . implode(', ', $failed) . ' (gałąź ' . BRANCH . ').'];
    }
}
