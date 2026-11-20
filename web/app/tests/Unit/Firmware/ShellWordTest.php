<?php

declare(strict_types=1);

namespace Tests\Unit\Firmware;

use App\Firmware\ShellWord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tekst zamówienia w skrypcie kompilacji: zwykły bez zmian, ze znakami specjalnymi powłoki — w cudzysłowie,
 * a echo wypisuje go dosłownie.
 */
final class ShellWordTest extends TestCase
{
    public function testZwyklyTekstBezZmian(): void
    {
        self::assertSame('Gosund', ShellWord::quote('Gosund'));
        self::assertSame('Sonoff Basic R2', ShellWord::quote('Sonoff Basic R2'));
        self::assertSame('SONOFF_TX_T3_3_CHANNELS_', ShellWord::quote('SONOFF_TX_T3_3_CHANNELS_'));
        self::assertSame('', ShellWord::quote(''));
        self::assertSame('""', ShellWord::quote('""'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function specialTexts(): iterable
    {
        yield 'nawiasy' => ['Sonoff TX T3 (3 channels)'];
        yield 'apostrof' => ["Shelly's 1PM"];
        yield 'podstawienie polecenia' => ['$(touch /tmp/ggb-shellword) `id`'];
        yield 'definicja JSON' => ['{"NAME":"Sonoff Dual R3 (v2)","GPIO":[32,0,576]}'];
        yield 'operatory' => ['A & B; C | D > E < F'];
    }

    #[DataProvider('specialTexts')]
    public function testEchoWypisujeTekstDoslownie(string $text): void
    {
        exec('bash -c ' . escapeshellarg('echo ' . ShellWord::quote($text)) . ' 2>&1', $output, $code);

        self::assertSame(0, $code, implode("\n", $output));
        self::assertSame([$text], $output);
    }

    public function testDefinicjaWFladzeKodyOsemkowe(): void
    {
        self::assertSame('{"NAME":"Sonoff TX T3 (3 channels)"}', ShellWord::defineText('{"NAME":"Sonoff TX T3 (3 channels)"}'));
        self::assertSame('{"NAME":"it\\047s \\044(id) \\140id\\140"}', ShellWord::defineText('{"NAME":"it\'s $(id) `id`"}'));
    }

    public function testDefinicjaWFladzeNieWykonujeSieWBashu(): void
    {
        // Flaga jak w Build::prepareOptions(), w podwójnym cudzysłowie jak --build-property w skrypcie
        $json = ShellWord::defineText('{"NAME":"it\'s $(echo X) `echo Y`"}');
        $flag = "'-DTEMPLATE_JSON=\\\"" . str_replace('"', '\\\\\"', $json) . "\\\"'";
        exec('bash -c ' . escapeshellarg('printf "%s" "' . $flag . '"') . ' 2>&1', $output, $code);

        self::assertSame(0, $code, implode("\n", $output));
        self::assertSame(["'-DTEMPLATE_JSON=\"{\\\"NAME\\\":\\\"it\\047s \\044(echo X) \\140echo Y\\140\\\"}\"'"], $output);
    }
}
