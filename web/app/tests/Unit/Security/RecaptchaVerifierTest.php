<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use App\Security\RecaptchaVerifier;
use App\Settings\SecretCipher;
use App\Settings\Section\RecaptchaSettings;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsProvider;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class RecaptchaVerifierTest extends TestCase
{
    public function testOchronaWylaczonaGdyBrakKluczy(): void
    {
        $verifier = new RecaptchaVerifier($this->settings('', ''));

        self::assertFalse($verifier->isEnabled());
        self::assertSame('', $verifier->siteKey());
    }

    public function testOchronaWylaczonaGdyBrakujeJednegoZKluczy(): void
    {
        self::assertFalse((new RecaptchaVerifier($this->settings('klucz-witryny', '')))->isEnabled());
        self::assertFalse((new RecaptchaVerifier($this->settings('', 'klucz-tajny')))->isEnabled());
    }

    public function testOchronaWlaczonaGdySaObaKlucze(): void
    {
        $verifier = new RecaptchaVerifier($this->settings('klucz-witryny', 'klucz-tajny'));

        self::assertTrue($verifier->isEnabled());
        self::assertSame('klucz-witryny', $verifier->siteKey());
    }

    public function testWylaczonaOchronaPrzepuszczaPusteZadanie(): void
    {
        self::assertTrue((new RecaptchaVerifier($this->settings('', '')))->verify(''));
    }

    public function testWlaczonaOchronaOdrzucaZadanieBezTokenu(): void
    {
        self::assertFalse((new RecaptchaVerifier($this->settings('klucz-witryny', 'klucz-tajny')))->verify(''));
    }

    public function testPrzelacznikWylaczaOchroneBezKasowaniaKluczy(): void
    {
        $verifier = new RecaptchaVerifier($this->settings('klucz-witryny', 'klucz-tajny', '0'));

        self::assertFalse($verifier->isEnabled());
        self::assertTrue($verifier->verify(''), 'przy wyłączonej ochronie żądanie bez tokenu przechodzi');
        // Klucze zostają w ustawieniach — ponowne włączenie nie wymaga ich wpisywania
        self::assertSame('klucz-witryny', $verifier->siteKey());
    }

    public function testPrzelacznikBezKluczyNieWlaczaOchrony(): void
    {
        self::assertFalse((new RecaptchaVerifier($this->settings('', '', '1')))->isEnabled());
    }

    public function testSpacjeWKluczachNieWlaczajaOchrony(): void
    {
        self::assertFalse((new RecaptchaVerifier($this->settings('   ', "\n")))->isEnabled());
    }

    /** Ustawienia jak z bazy — SettingsProvider jest klasą finalną, więc bez atrapy */
    private function settings(string $siteKey, string $secret, string $enabled = '1'): SettingsProvider
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([
            ['name' => 'recaptcha.enabled', 'value' => $enabled, 'encrypted' => 0],
            ['name' => 'recaptcha.site_key', 'value' => $siteKey, 'encrypted' => 0],
            ['name' => 'recaptcha.secret', 'value' => $secret, 'encrypted' => 0],
        ]);

        return new SettingsProvider($connection, new SettingsCatalog([new RecaptchaSettings()]), new SecretCipher(null));
    }
}
