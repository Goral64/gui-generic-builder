<?php

declare(strict_types=1);

namespace Tests\Unit\Firmware;

use App\Firmware\JsonBoard;
use PHPUnit\Framework\TestCase;

/**
 * Nazwa płytki z definicji JSON musi zmieścić się w kolumnie zamówienia (firmware_builds.board_name).
 */
final class JsonBoardNameTest extends TestCase
{
    public function testDlugoscNazwyLiczonaWZnakach(): void
    {
        self::assertFalse(JsonBoard::nameTooLong(self::board(str_repeat('ł', JsonBoard::NAME_MAX))));
        self::assertTrue(JsonBoard::nameTooLong(self::board(str_repeat('ł', JsonBoard::NAME_MAX + 1))));
    }

    public function testBrakNazwyAlboBlednyJsonToInnyKomunikat(): void
    {
        self::assertFalse(JsonBoard::nameTooLong('{"GPIO":[]}'));
        self::assertFalse(JsonBoard::nameTooLong('{NAME'));
        self::assertFalse(JsonBoard::nameTooLong(''));
    }

    private static function board(string $name): string
    {
        return (string) json_encode(['NAME' => $name, 'GPIO' => [17, 255]]);
    }
}
