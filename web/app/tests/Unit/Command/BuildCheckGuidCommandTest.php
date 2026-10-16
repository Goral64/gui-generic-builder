<?php

declare(strict_types=1);

namespace Tests\Unit\Command;

use App\Command\BuildCheckGuidCommand;
use arduino_cli\StoredOptions;
use PHPUnit\Framework\TestCase;

/**
 * Przyczyny innego GUID po ponowieniu zamówienia (app:build:check-guid), w tym opcje wycofane z builder.json.
 */
final class BuildCheckGuidCommandTest extends TestCase
{
    private const AVAILABLE = ['FCPU160', 'SUPLA_RELAY', 'SUPLA_RGBW'];
    private const INTERNAL = ['NDEBUG', 'TEMPLATE_BOARD_JSON'];
    private const HASH = '599b16302f0c7db511ce75fe16523045';

    /**
     * @return array{hash: string, board: string, fcpu: string, json_board: string, json_definition: string}
     */
    private static function row(string $board = 'esp32:esp32:esp32', string $fcpu = '', string $jsonBoard = '', string $jsonDefinition = ''): array
    {
        return ['hash' => self::HASH, 'board' => $board, 'fcpu' => $fcpu, 'json_board' => $jsonBoard, 'json_definition' => $jsonDefinition];
    }

    /**
     * @param list<string>          $ordered
     * @param array<string, string> $replacements
     */
    private static function carried(array $ordered, array $replacements = []): StoredOptions
    {
        return StoredOptions::resolve($ordered, self::AVAILABLE, $replacements, self::INTERNAL);
    }

    public function testZgodnyMimoWycofanychOpcji(): void
    {
        self::assertSame('zgodny', BuildCheckGuidCommand::reason(self::row(), self::HASH, self::carried(['SUPLA_CONFIG'])));
    }

    public function testOpcjaBezNastepcy(): void
    {
        self::assertSame(
            'INNY: opcje wycofane z builder.json',
            BuildCheckGuidCommand::reason(self::row(), 'inny', self::carried(['SUPLA_RELAY', 'SUPLA_CONFIG'])),
        );
    }

    public function testOpcjaZastapionaPolemReplaces(): void
    {
        self::assertSame(
            'INNY: opcje wycofane z builder.json',
            BuildCheckGuidCommand::reason(self::row(), 'inny', self::carried(['SUPLA_CCT'], ['SUPLA_CCT' => 'SUPLA_RGBW'])),
        );
    }

    public function testFlagiBuilderaToNieOpcjeWycofane(): void
    {
        self::assertSame(
            'INNY: inna przyczyna',
            BuildCheckGuidCommand::reason(self::row(), 'inny', self::carried(['NDEBUG', 'TEMPLATE_BOARD_JSON', 'SUPLA_RELAY'])),
        );
    }

    public function testWczesniejszePrzyczynyMajaPierwszenstwo(): void
    {
        $withdrawn = self::carried(['SUPLA_CONFIG']);

        self::assertSame('INNY: szablon JSON', BuildCheckGuidCommand::reason(self::row(jsonBoard: 'SONOFF_BASIC'), 'inny', $withdrawn));
        self::assertSame('INNY: JSON użytkownika', BuildCheckGuidCommand::reason(self::row(jsonDefinition: '{"GPIO":[]}'), 'inny', $withdrawn));
        self::assertSame('INNY: taktowanie 160 MHz', BuildCheckGuidCommand::reason(self::row('esp8266:esp8266:generic', ',xtal=160'), 'inny', $withdrawn));
        // Pusty JSON użytkownika zapisany jako "" to nie JSON użytkownika
        self::assertSame('INNY: opcje wycofane z builder.json', BuildCheckGuidCommand::reason(self::row(jsonDefinition: '""'), 'inny', $withdrawn));
    }
}
