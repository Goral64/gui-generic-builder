<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use App\Firmware\Guid;
use PHPUnit\Framework\TestCase;

final class GuidTest extends TestCase
{
    public function testCleanRemovesNonHexCharactersAndLowercases(): void
    {
        self::assertSame('0123abcd', Guid::clean('{01-23-AB-CD}'));
    }

    public function testVerifyAcceptsOnly32HexCharacters(): void
    {
        self::assertTrue(Guid::verify('01234567-89AB-CDEF-0123-456789abcdef'));
        self::assertFalse(Guid::verify('0123456789abcdef'));
    }

    public function testFormatWithHyphens(): void
    {
        self::assertSame(
            '01234567-89ab-cdef-0123-456789abcdef',
            Guid::format('0123456789ABCDEF0123456789ABCDEF', true),
        );
    }

    public function testFormatWithHyphensUppercase(): void
    {
        self::assertSame(
            '01234567-89AB-CDEF-0123-456789ABCDEF',
            Guid::format('0123456789abcdef0123456789abcdef', true, true),
        );
    }
}
