<?php

/**
 * GUI-Generic Builder
 * SecretCipher.php — szyfrowanie sekretów zapisywanych w bazie (sodium secretbox)
 * Klucz: SETTINGS_ENCRYPTION_KEY (base64, 32 bajty) — poza bazą, w .env.
 * @author Goral64
 */

namespace App\Settings;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function base64_decode;
use function base64_encode;
use function random_bytes;
use function sodium_crypto_secretbox;
use function sodium_crypto_secretbox_keygen;
use function sodium_crypto_secretbox_open;
use function str_starts_with;
use function strlen;
use function substr;

use const SODIUM_CRYPTO_SECRETBOX_KEYBYTES;
use const SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;

final class SecretCipher
{
    private const PREFIX = 'v1:';

    private ?string $key = null;

    public function __construct(
        #[Autowire('%env(default::SETTINGS_ENCRYPTION_KEY)%')]
        ?string $encodedKey,
    ) {
        if ($encodedKey === null || $encodedKey === '') {
            return;
        }
        $key = base64_decode($encodedKey, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new \RuntimeException('SETTINGS_ENCRYPTION_KEY musi zawierać 32 bajty zakodowane base64 (app:settings:generate-key)');
        }
        $this->key = $key;
    }

    public static function generateKey(): string
    {
        return base64_encode(sodium_crypto_secretbox_keygen());
    }

    public function isAvailable(): bool
    {
        return $this->key !== null;
    }

    public function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->requireKey()));
    }

    public function decrypt(string $encrypted): string
    {
        if (!str_starts_with($encrypted, self::PREFIX)) {
            throw new \RuntimeException('Nieznany format zaszyfrowanej wartości');
        }
        $raw = base64_decode(substr($encrypted, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new \RuntimeException('Uszkodzona zaszyfrowana wartość');
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->requireKey(),
        );
        if ($plain === false) {
            throw new \RuntimeException('Nie udało się odszyfrować wartości — inny klucz SETTINGS_ENCRYPTION_KEY?');
        }

        return $plain;
    }

    private function requireKey(): string
    {
        return $this->key ?? throw new \RuntimeException('Brak klucza SETTINGS_ENCRYPTION_KEY — sekretów nie można zapisać ani odczytać z bazy');
    }
}
