<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Service\TransientBuildErrors;
use PHPUnit\Framework\TestCase;

/**
 * Błąd przejściowy: katalog kompilacji zniknął w trakcie pracy (np. dwie kompilacje tego samego szkicu naraz).
 */
final class TransientBuildErrorsTest extends TestCase
{
    public function testZnikajacyKatalogKompilacjiJestPrzejsciowy(): void
    {
        $log = "GUI-Generic_bv6.1_gv26.09.22_pl_aa8830f88cb2eee4889a5ecc30d843c7/libraries/SuplaDevice/src/supla/clock/clock.cpp:320:2:"
            . " fatal error: opening dependency file .cache/arduino/sketches/F881B13DC786C3CF57FB2E7F0DDA1221/libraries/"
            . "SuplaDevice/supla/clock/clock.cpp.d: No such file or directory\ncompilation terminated.";

        self::assertTrue(TransientBuildErrors::isTransient($log));
    }

    public function testBladKoduNieJestPrzejsciowy(): void
    {
        self::assertFalse(TransientBuildErrors::isTransient(
            "src/main.cpp:10:5: error: 'eth_clock_mode_t' has not been declared",
        ));
        self::assertFalse(TransientBuildErrors::isTransient(
            'fatal error: SuplaDevice.h: No such file or directory',
        ));
        self::assertFalse(TransientBuildErrors::isTransient(null));
    }
}
