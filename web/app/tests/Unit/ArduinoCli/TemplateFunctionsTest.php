<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use App\Firmware\CPU;
use arduino_cli\EnumCpp;
use arduino_cli\GpioRules;
use App\Firmware\GPIO;
use App\Firmware\JsonBoard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Funkcje szablonów z src/template/tasmota_functions.h (SuplaDeviceGUI) i ich odwzorowanie na opcje kompilacji.
 */
final class TemplateFunctionsTest extends TestCase
{
    // Fragment enuma FunctionNew w układzie jak w SuplaDeviceGUI (wartości niejawne, komentarz, #ifdef)
    private const ENUM = <<<'CPP'
          NewNone = 0,
          NewUsers = 1,
          NewButton1 = 32,
          NewButton2,
          NewButton3, // komentarz
          NewBL0939Rx = 8128,
        #ifdef ARDUINO_ARCH_ESP8266
          NewBL0942Rx = 7520,
        #else
          NewBL0942Rx = 8160,
        #endif
          NewADE7953_IRQ = 3456,
          NewButtonResistorLadder
        CPP;

    // Kody własne SuplaDeviceGUI i TM1621 (stan z upstream 26b65c4)
    private const ENUM_NX = <<<'CPP'
          NewTm1621Cs = 9184,
          SuplaTftCs = 60002,
          SuplaWts01Rx = 60012,
          SuplaWts01Power,
          SuplaMax6675Cs = 60100,
          SuplaMax31855Cs = 60164,
        CPP;

    public function testEnumBezPrzecinkowIPreprocesora(): void
    {
        self::assertSame([
            0 => 'NewNone',
            1 => 'NewUsers',
            32 => 'NewButton1',
            33 => 'NewButton2',
            34 => 'NewButton3',
            8128 => 'NewBL0939Rx',
            7520 => 'NewBL0942Rx',
            8160 => 'NewBL0942Rx',
            3456 => 'NewADE7953_IRQ',
            3457 => 'NewButtonResistorLadder',
        ], EnumCpp::makeArrayFromEnum(self::ENUM));
    }

    /**
     * @return iterable<string, array{int, string, string, list<string>}>
     */
    public static function funkcje(): iterable
    {
        yield 'PZEM-004 Rx' => [1504, CPU::ESP8266, 'PZEM004 Rx', ['SUPLA_PZEM']];
        yield 'BL0939 Tx (Serial Tx w Tasmocie)' => [3200, CPU::ESP32, 'BL0939 Tx', ['SUPLA_BL0939']];
        yield 'BL0939 Rx' => [8128, CPU::ESP32, 'BL0939 Rx', ['SUPLA_BL0939']];
        yield 'CSE7761 Tx' => [7296, CPU::ESP8266, 'CSE7761 Tx', ['SUPLA_CSE7761']];
        yield 'CSE7761 Rx' => [7328, CPU::ESP32C3, 'CSE7761 Rx', ['SUPLA_CSE7761']];
        yield 'BL0942 Rx na ESP8266' => [7520, CPU::ESP8266, 'BL0942 Rx', ['SUPLA_BL0942']];
        yield 'BL0942 Rx 2 na ESP8285' => [7521, CPU::ESP8285, 'BL0942 Rx', ['SUPLA_BL0942']];
        yield 'BL0942 Rx na ESP32' => [8160, CPU::ESP32, 'BL0942 Rx', ['SUPLA_BL0942']];
        yield 'BL0942 Rx 8 na ESP32-S3' => [8167, CPU::ESP32S3, 'BL0942 Rx', ['SUPLA_BL0942']];
        yield 'TFT CS' => [60002, CPU::ESP32, 'TFT CS', ['SUPLA_TFT_ILI9341']];
    }

    /**
     * @param list<string> $options
     */
    #[DataProvider('funkcje')]
    public function testFunkcjaIOpcje(int $gpio, string $cpu, string $function, array $options): void
    {
        self::assertSame($function, GPIO::getFunction(JsonBoard::FORMAT_NEW, $gpio, $cpu));
        self::assertSame($options, GPIO::OPTION[$function]);
    }

    public function testKodBl0942InnegoUkladuNieJestBl0942(): void
    {
        self::assertSame(8160, GPIO::getFunction(JsonBoard::FORMAT_NEW, 8160, CPU::ESP8266));
        self::assertSame(7520, GPIO::getFunction(JsonBoard::FORMAT_NEW, 7520, CPU::ESP32));
        self::assertSame(8168, GPIO::getFunction(JsonBoard::FORMAT_NEW, 8168, CPU::ESP32));
    }

    public function testRejestracjaBl0942ZaleznaOdUkladu(): void
    {
        $this->withEnum(function (): void {
            self::assertTrue(GPIO::isRegistered(JsonBoard::FORMAT_NEW, 7527, CPU::ESP8266));
            self::assertFalse(GPIO::isRegistered(JsonBoard::FORMAT_NEW, 8160, CPU::ESP8266));
            self::assertTrue(GPIO::isRegistered(JsonBoard::FORMAT_NEW, 8160, CPU::ESP32S3));
            self::assertFalse(GPIO::isRegistered(JsonBoard::FORMAT_NEW, 7520, CPU::ESP32));
            self::assertTrue(GPIO::isRegistered(JsonBoard::FORMAT_NEW, 33, CPU::ESP32));
            self::assertFalse(GPIO::isRegistered(JsonBoard::FORMAT_NEW, 35, CPU::ESP32));
        });
    }

    public function testNazwaZEnuma(): void
    {
        $this->withEnum(function (): void {
            self::assertSame('SuplaWts01Rx', GPIO::enumName(JsonBoard::FORMAT_NEW, 60012, CPU::ESP32));
            self::assertSame('NewBL0942Rx', GPIO::enumName(JsonBoard::FORMAT_NEW, 7523, CPU::ESP8266));
            self::assertSame('NewBL0942Rx', GPIO::enumName(JsonBoard::FORMAT_NEW, 8160, CPU::ESP32));
            self::assertNull(GPIO::enumName(JsonBoard::FORMAT_NEW, 8160, CPU::ESP8266));
            self::assertNull(GPIO::enumName(JsonBoard::FORMAT_NEW, 60099, CPU::ESP32));
            // Stary format: kod 18 (Button 2 w Tasmocie) → kod nowego formatu → nazwa z enuma
            self::assertSame('NewButton2', GPIO::enumName(JsonBoard::FORMAT_OLD, 18, CPU::ESP8266));
        });
    }

    public function testOpcjeWyznaczaBuilderYaml(): void
    {
        $rules = GpioRules::fromConfig([
            'CZUJNIKI' => [
                'SUPLA_WTS01' => ['gpio' => ['SuplaWts01Rx', 'SuplaWts01Power']],
                'SUPLA_INNY_BL0942' => ['gpio' => ['NewBL0942Rx']],
                'SUPLA_THERMOCOUPLE' => ['gpio' => ['SuplaMax6675Cs']],
            ],
            'GPIO' => ['noOption' => ['SuplaTftCs'], 'ranges' => ['SuplaMax6675Cs' => 64]],
        ]);
        $this->withEnum(function () use ($rules): void {
            self::assertSame(['SUPLA_WTS01'], GPIO::options(JsonBoard::FORMAT_NEW, 60013, CPU::ESP32, $rules));
            self::assertSame(['SUPLA_INNY_BL0942'], GPIO::options(JsonBoard::FORMAT_NEW, 8161, CPU::ESP32, $rules));
            // Zakres: kolejne czujniki pod kolejnymi kodami
            self::assertSame(['SUPLA_THERMOCOUPLE'], GPIO::options(JsonBoard::FORMAT_NEW, 60100, CPU::ESP32, $rules));
            self::assertSame(['SUPLA_THERMOCOUPLE'], GPIO::options(JsonBoard::FORMAT_NEW, 60163, CPU::ESP32, $rules));
            self::assertSame('SuplaMax6675Cs', GPIO::enumName(JsonBoard::FORMAT_NEW, 60163, CPU::ESP32, $rules));
            self::assertSame('SuplaMax31855Cs', GPIO::enumName(JsonBoard::FORMAT_NEW, 60164, CPU::ESP32, $rules));
            self::assertNull(GPIO::enumName(JsonBoard::FORMAT_NEW, 60165, CPU::ESP32, $rules));
            self::assertNull(GPIO::enumName(JsonBoard::FORMAT_NEW, 60101, CPU::ESP32));
            // Funkcja bez opcji i pola bez funkcji (None, User w starym i nowym formacie)
            self::assertSame([], GPIO::options(JsonBoard::FORMAT_NEW, 60002, CPU::ESP32, $rules));
            self::assertSame([], GPIO::options(JsonBoard::FORMAT_NEW, 0, CPU::ESP32, $rules));
            self::assertSame([], GPIO::options(JsonBoard::FORMAT_NEW, 1, CPU::ESP32, $rules));
            self::assertSame([], GPIO::options(JsonBoard::FORMAT_OLD, 255, CPU::ESP8266, $rules));
            // Funkcja spoza builder.yaml nie ma obsługi, także gdy zna ją tablica buildera
            self::assertNull(GPIO::options(JsonBoard::FORMAT_NEW, 33, CPU::ESP32, $rules));
            self::assertNull(GPIO::options(JsonBoard::FORMAT_NEW, 9184, CPU::ESP32, $rules));
        });
    }

    public function testBezPolaGpioTablicaBuildera(): void
    {
        $this->withEnum(function (): void {
            self::assertSame(['SUPLA_BUTTON'], GPIO::options(JsonBoard::FORMAT_NEW, 33, CPU::ESP32, new GpioRules()));
            self::assertSame(['SUPLA_TFT_ILI9341'], GPIO::options(JsonBoard::FORMAT_NEW, 60002, CPU::ESP32, new GpioRules()));
            self::assertNull(GPIO::options(JsonBoard::FORMAT_NEW, 9184, CPU::ESP32, new GpioRules()));
        });
    }

    public function testNazwaWTabeliPinow(): void
    {
        $this->withEnum(function (): void {
            self::assertSame('TFT CS', GPIO::label(JsonBoard::FORMAT_NEW, 60002, CPU::ESP32));
            self::assertSame('SuplaWts01Rx', GPIO::label(JsonBoard::FORMAT_NEW, 60012, CPU::ESP32));
            self::assertSame(60099, GPIO::label(JsonBoard::FORMAT_NEW, 60099, CPU::ESP32));
        });
    }

    /**
     * Singleton bez konstruktora — enum z fragmentu w teście, bez czytania tasmota_functions.h ze źródeł firmware.
     */
    private function withEnum(callable $test): void
    {
        $instances = new \ReflectionProperty(GPIO::class, 'instances');
        $registered = new \ReflectionProperty(GPIO::class, 'registered');
        $previousInstances = $instances->getValue();
        $previous = $registered->getValue();
        $instances->setValue(null, [GPIO::class => (new \ReflectionClass(GPIO::class))->newInstanceWithoutConstructor()]);
        $registered->setValue(null, [JsonBoard::FORMAT_NEW => EnumCpp::makeArrayFromEnum(self::ENUM . "\n" . self::ENUM_NX)]);
        try {
            $test();
        } finally {
            $instances->setValue(null, $previousInstances);
            $registered->setValue(null, $previous);
        }
    }
}
