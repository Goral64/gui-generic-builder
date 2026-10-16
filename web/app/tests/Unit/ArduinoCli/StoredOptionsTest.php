<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use arduino_cli\StoredOptions;
use PHPUnit\Framework\TestCase;

/**
 * Opcje zapisanego zamówienia przy ponowieniu przez GUID: następcy z pola „replaces”, ostrzeżenie o brakujących.
 */
final class StoredOptionsTest extends TestCase
{
    private const AVAILABLE = ['FCPU160', 'SUPLA_RELAY', 'SUPLA_BUTTON', 'SUPLA_RGBW'];
    private const INTERNAL = ['NDEBUG', 'TEMPLATE_BOARD_JSON'];

    public function testWycofanaOpcjaPrzechodziNaNastepce(): void
    {
        $result = StoredOptions::resolve(['NDEBUG', 'SUPLA_CCT', 'SUPLA_RELAY'], self::AVAILABLE, ['SUPLA_CCT' => 'SUPLA_RGBW'], self::INTERNAL);

        self::assertEqualsCanonicalizing(['NDEBUG', 'SUPLA_CCT', 'SUPLA_RELAY', 'SUPLA_RGBW'], $result->checked);
        self::assertSame(['SUPLA_CCT' => 'SUPLA_RGBW'], $result->replaced);
        self::assertSame([], $result->missing);
    }

    public function testNastepcaJuzWZamowieniuNieJestDublowany(): void
    {
        $result = StoredOptions::resolve(['SUPLA_CCT', 'SUPLA_RGBW'], self::AVAILABLE, ['SUPLA_CCT' => 'SUPLA_RGBW'], self::INTERNAL);

        self::assertSame(['SUPLA_CCT', 'SUPLA_RGBW'], $result->checked);
        self::assertSame(['SUPLA_CCT' => 'SUPLA_RGBW'], $result->replaced);
    }

    public function testOpcjaBezNastepcyNaLiscieBrakujacych(): void
    {
        $result = StoredOptions::resolve(['SUPLA_CONFIG', 'SUPLA_RELAY', 'TEMPLATE_BOARD_JSON'], self::AVAILABLE, [], self::INTERNAL);

        self::assertSame(['SUPLA_CONFIG'], $result->missing);
        self::assertSame([], $result->replaced);
    }

    public function testNastepcaSpozaFormularzaNieJestZastepstwem(): void
    {
        $result = StoredOptions::resolve(['SUPLA_CCT'], self::AVAILABLE, ['SUPLA_CCT' => 'SUPLA_LED'], self::INTERNAL);

        self::assertSame(['SUPLA_CCT'], $result->missing);
        self::assertSame(['SUPLA_CCT'], $result->checked);
    }
}
