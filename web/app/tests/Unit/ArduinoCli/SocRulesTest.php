<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use arduino_cli\SocRules;
use PHPUnit\Framework\TestCase;

/**
 * Reguły pola „soc” z builder.json: only, exclude, oba naraz, brak pola, nieznane układy.
 */
final class SocRulesTest extends TestCase
{
    private function rules(): SocRules
    {
        return SocRules::fromConfig([
            'version' => '1.2.3',
            'opts' => ['SUPLA_CONFIG'],
            'ETHERNET' => [
                'SUPLA_ETH01_LAN8720' => ['name' => 'LAN8720', 'soc' => ['only' => ['esp32']]],
                'SUPLA_ENC28J60' => ['name' => 'ENC28J60'],
            ],
            'CZUJNIKI' => [
                'SUPLA_X' => ['name' => 'X', 'soc' => ['exclude' => ['esp32c3', 'esp32c6']]],
                'SUPLA_OBA' => ['name' => 'Oba', 'soc' => ['only' => ['esp32s3'], 'exclude' => ['esp32']]],
                'SUPLA_PUSTE' => ['name' => 'Puste', 'soc' => ['only' => []]],
                'SUPLA_C5' => ['name' => 'Tylko przyszłe', 'soc' => ['only' => ['esp32', 'ESP32C5']]],
            ],
        ]);
    }

    public function testOnlyDopuszczaTylkoWymienioneUklady(): void
    {
        $rules = $this->rules();
        self::assertTrue($rules->allows('SUPLA_ETH01_LAN8720', 'esp32'));
        self::assertFalse($rules->allows('SUPLA_ETH01_LAN8720', 'esp32c3'));
        self::assertFalse($rules->allows('SUPLA_ETH01_LAN8720', 'esp8266'));
    }

    public function testExcludeBlokujeWymienioneUklady(): void
    {
        $rules = $this->rules();
        self::assertFalse($rules->allows('SUPLA_X', 'esp32c3'));
        self::assertTrue($rules->allows('SUPLA_X', 'esp32'));
    }

    public function testOnlyMaPierwszenstwoPrzedExclude(): void
    {
        $rules = $this->rules();
        self::assertTrue($rules->allows('SUPLA_OBA', 'esp32s3'));
        self::assertFalse($rules->allows('SUPLA_OBA', 'esp32c3'));
    }

    public function testBrakPolaPustaListaINieznanyUkladNiczegoNieBlokuja(): void
    {
        $rules = $this->rules();
        self::assertTrue($rules->allows('SUPLA_ENC28J60', 'esp32c3'));
        self::assertTrue($rules->allows('SUPLA_PUSTE', 'esp32c3'));
        self::assertTrue($rules->allows('SUPLA_ETH01_LAN8720', ''));
        self::assertArrayNotHasKey('SUPLA_PUSTE', $rules->rules());
    }

    public function testIdentyfikatoryBezWzgleduNaWielkoscLiter(): void
    {
        self::assertTrue($this->rules()->allows('SUPLA_C5', 'esp32c5'));
    }

    public function testListaOpcjiNiedostepnych(): void
    {
        self::assertSame(
            ['SUPLA_ETH01_LAN8720', 'SUPLA_X'],
            $this->rules()->unsupported(['SUPLA_ETH01_LAN8720', 'SUPLA_ENC28J60', 'SUPLA_X'], 'esp32c3'),
        );
        self::assertSame([], $this->rules()->unsupported(['SUPLA_ETH01_LAN8720', 'SUPLA_X'], 'esp32'));
    }
}
