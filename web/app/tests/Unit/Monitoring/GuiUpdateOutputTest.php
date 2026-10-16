<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\GuiUpdateOutput;
use PHPUnit\Framework\TestCase;

final class GuiUpdateOutputTest extends TestCase
{
    public function testOdczytujeWersjeICommitZUdanejAktualizacji(): void
    {
        $parsed = GuiUpdateOutput::fromScriptOutput(
            "GUI: 26.07.03 => 26.07.02a\n"
            . "BUILDER: 6.1 => 6.1\n"
            . "cd /app_data/github/gg\n"
            . "Kod GUI-Generic zaktualizowany: b9a7af3f Poprawa listy GPIO dla ESP32\n",
        );

        self::assertSame('26.07.02a', $parsed->fromVersion, 'druga wartość to wersja sprzed aktualizacji');
        self::assertSame('26.07.03', $parsed->toVersion, 'pierwsza wartość to wersja z repozytorium');
        self::assertSame('b9a7af3f', $parsed->commit);
    }

    public function testRozpoznajeInstancjeTestowa(): void
    {
        $parsed = GuiUpdateOutput::fromScriptOutput("GUI (test): 26.08.01 => 26.07.02a\nBUILDER (test): 6.1 => 6.1\n");

        self::assertSame('26.07.02a', $parsed->fromVersion);
        self::assertSame('26.08.01', $parsed->toVersion);
    }

    public function testNieudanaAktualizacjaNieMaCommita(): void
    {
        $parsed = GuiUpdateOutput::fromScriptOutput(
            "GUI: 26.08.01 => 26.07.02a\nAktualizacja kodu GUI-Generic nie powiodła się, przywracam poprzednią wersję...\n",
        );

        self::assertSame('26.07.02a', $parsed->fromVersion);
        self::assertSame('26.08.01', $parsed->toVersion);
        self::assertNull($parsed->commit);
    }

    public function testOdczytujeZapisanaWersjeBuilderJson(): void
    {
        $parsed = GuiUpdateOutput::fromScriptOutput("GUI: 26.09.23 => 26.09.23\nJSON: 6.1.1 => 6.1.0\n");

        self::assertSame('6.1.0', $parsed->fromJson);
        self::assertSame('', GuiUpdateOutput::fromScriptOutput("GUI: 26.07.03 => 26.07.02a\nBUILDER: 6.1 => 6.1\n")->fromJson);
    }

    public function testPusteWyjscieDajePusteWartosci(): void
    {
        $parsed = GuiUpdateOutput::fromScriptOutput('');

        self::assertSame('', $parsed->fromVersion);
        self::assertSame('', $parsed->toVersion);
        self::assertNull($parsed->commit);
    }

    public function testNieczytelneWyjscieNieWywracaOdczytu(): void
    {
        $parsed = GuiUpdateOutput::fromScriptOutput("bash: git: command not found\nexit 127\n");

        self::assertSame('', $parsed->fromVersion);
        self::assertNull($parsed->commit);
    }
}
