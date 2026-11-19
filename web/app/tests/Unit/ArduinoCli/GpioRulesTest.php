<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use arduino_cli\GpioRules;
use PHPUnit\Framework\TestCase;

/**
 * Pole „gpio” z builder.yaml: funkcje szablonów włączające opcje.
 */
final class GpioRulesTest extends TestCase
{
    private function rules(): GpioRules
    {
        return GpioRules::fromConfig([
            'version' => '26.11.19',
            'opts' => ['SUPLA_CONFIG'],
            'CZUJNIKI' => [
                'SUPLA_WTS01' => ['name' => 'WTS01', 'gpio' => ['SuplaWts01Rx', 'SuplaWts01Power']],
                'SUPLA_TM1621' => ['name' => 'TM1621', 'gpio' => ['NewTm1621Cs', 'NewTm1621Cs', 'zła nazwa', 5]],
                'SUPLA_BEZ_GPIO' => ['name' => 'Bez pola'],
                'SUPLA_PUSTE' => ['name' => 'Puste', 'gpio' => []],
            ],
            'PRZYCISKI' => [
                'SUPLA_BUTTON' => ['gpio' => ['NewButton1']],
                'SUPLA_ACTION_TRIGGER' => ['gpio' => ['NewButton1']],
            ],
        ]);
    }

    public function testFunkcjaWlaczaOpcje(): void
    {
        $rules = $this->rules();
        self::assertSame(['SUPLA_WTS01'], $rules->options('SuplaWts01Rx'));
        self::assertSame(['SUPLA_WTS01'], $rules->options('SuplaWts01Power'));
        self::assertSame(['SUPLA_TM1621'], $rules->options('NewTm1621Cs'));
    }

    public function testFunkcjaWKilkuOpcjach(): void
    {
        self::assertSame(['SUPLA_BUTTON', 'SUPLA_ACTION_TRIGGER'], $this->rules()->options('NewButton1'));
    }

    public function testFunkcjaBezOpisuINiepoprawneNazwy(): void
    {
        $rules = $this->rules();
        self::assertNull($rules->options('NewRelay1'));
        self::assertNull($rules->options(null));
        self::assertNull($rules->options('zła nazwa'));
        self::assertSame(['SuplaWts01Rx', 'SuplaWts01Power', 'NewTm1621Cs', 'NewButton1'], array_keys($rules->rules()));
    }

    public function testNazwySpozaEnuma(): void
    {
        $enum = [32 => 'NewButton1', 60012 => 'SuplaWts01Rx', 60013 => 'SuplaWts01Power'];
        self::assertSame(['NewTm1621Cs'], $this->rules()->unknownFunctions($enum));
    }
}
