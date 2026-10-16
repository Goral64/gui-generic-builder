<?php

declare(strict_types=1);

namespace Tests\Unit\Converter;

use App\Converter\FeedbackSanitizer;
use PHPUnit\Framework\TestCase;

/**
 * Serwer czyści dane dostępowe z pliku zgłoszenia niezależnie od przeglądarki — te same wartości zastępcze co
 * anonymizeDat() w public/scripts/gg-sdg-converter.js.
 */
final class FeedbackSanitizerTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../js/fixtures';

    public function testCzysciPoczatekPlikuIZostawiaResztę(): void
    {
        foreach ((array) glob(self::FIXTURES . '/*.dat') as $file) {
            $original = (string) file_get_contents((string) $file);
            $clean = FeedbackSanitizer::sanitize($original);

            self::assertSame(strlen($original), strlen($clean), (string) $file);
            self::assertSame(substr($original, FeedbackSanitizer::PREFIX_SIZE), substr($clean, FeedbackSanitizer::PREFIX_SIZE));
            $head = substr($clean, 0, FeedbackSanitizer::PREFIX_SIZE);
            foreach (['TestWiFi', 'haslo-testowe', 'test@example.com', 'admin'] as $secret) {
                self::assertStringNotContainsString($secret, $head, (string) $file);
            }
            self::assertSame("\xA0\xA1\xA2\xA3", substr($clean, 0, 4));
            self::assertSame("svr0.supla.org\0", substr($clean, 263, 15));
            self::assertSame("GUI-Generic\0", substr($clean, 230, 12));
        }
    }

    public function testKrotkiPlikBezBledu(): void
    {
        self::assertSame(10, strlen(FeedbackSanitizer::sanitize(str_repeat('x', 10))));
    }
}
