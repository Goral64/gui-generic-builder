<?php

/**
 * GUI-Generic Builder
 * RecaptchaVerifier.php — weryfikacja reCAPTCHA; zabezpieczenie jest opcjonalne
 * Ochrona działa, gdy włączono przełącznik recaptcha.enabled i ustawiono oba klucze.
 * Wyłączenie przełącznikiem nie kasuje kluczy — można wrócić do ochrony bez ich ponownego wpisywania.
 * @author Goral64
 */

namespace App\Security;

use App\Settings\SettingsProvider;

use function file_get_contents;
use function http_build_query;
use function is_object;
use function json_decode;
use function stream_context_create;
use function trim;

final class RecaptchaVerifier
{
    private const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    public function __construct(
        private readonly SettingsProvider $settings,
    ) {}

    /**
     * Ochrona działa dopiero, gdy jest włączona przełącznikiem i ma oba klucze —
     * sam klucz witryny bez tajnego nic nie daje.
     */
    public function isEnabled(): bool
    {
        return $this->settings->getBool('recaptcha.enabled')
            && $this->siteKey() !== ''
            && trim($this->settings->get('recaptcha.secret')) !== '';
    }

    public function siteKey(): string
    {
        return trim($this->settings->get('recaptcha.site_key'));
    }

    public function verify(string $token, ?string $remoteIp = null): bool
    {
        if (!$this->isEnabled()) {
            return true;
        }
        if ($token === '') {
            return false;
        }

        try {
            $context = stream_context_create([
                'http' => [
                    'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                    'method' => 'POST',
                    'content' => http_build_query([
                        'secret' => $this->settings->get('recaptcha.secret'),
                        'response' => $token,
                        'remoteip' => $remoteIp ?? '',
                    ]),
                    'timeout' => 10,
                ],
            ]);
            $result = @file_get_contents(self::VERIFY_URL, false, $context);
            if ($result === false) {
                return false;
            }
            $data = json_decode($result);

            return is_object($data) && ($data->success ?? false) === true;
        } catch (\Exception) {
            return false;
        }
    }
}
