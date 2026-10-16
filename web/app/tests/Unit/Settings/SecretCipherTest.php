<?php

declare(strict_types=1);

namespace Tests\Unit\Settings;

use App\Settings\SecretCipher;
use PHPUnit\Framework\TestCase;

final class SecretCipherTest extends TestCase
{
    public function testEncryptsAndDecrypts(): void
    {
        $cipher = new SecretCipher(SecretCipher::generateKey());
        $encrypted = $cipher->encrypt('smtps://login:hasło@serwer:465');

        self::assertStringStartsWith('v1:', $encrypted);
        self::assertStringNotContainsString('hasło', $encrypted);
        self::assertSame('smtps://login:hasło@serwer:465', $cipher->decrypt($encrypted));
    }

    public function testEachEncryptionUsesNewNonce(): void
    {
        $cipher = new SecretCipher(SecretCipher::generateKey());

        self::assertNotSame($cipher->encrypt('sekret'), $cipher->encrypt('sekret'));
    }

    public function testWrongKeyCannotDecrypt(): void
    {
        $encrypted = (new SecretCipher(SecretCipher::generateKey()))->encrypt('sekret');

        $this->expectException(\RuntimeException::class);
        (new SecretCipher(SecretCipher::generateKey()))->decrypt($encrypted);
    }

    public function testWithoutKeyIsUnavailable(): void
    {
        $cipher = new SecretCipher(null);

        self::assertFalse($cipher->isAvailable());
        $this->expectException(\RuntimeException::class);
        $cipher->encrypt('sekret');
    }

    public function testRejectsInvalidKey(): void
    {
        $this->expectException(\RuntimeException::class);
        new SecretCipher('za-krótki');
    }
}
