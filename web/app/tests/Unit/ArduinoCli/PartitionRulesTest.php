<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use App\Firmware\PartitionRules;
use PHPUnit\Framework\TestCase;

final class PartitionRulesTest extends TestCase
{
    public function testOpcjaTylkoZWybranymiTabelami(): void
    {
        $rules = PartitionRules::fromConfig(['OTHER' => [
            'SUPLA_ZIGBEE' => ['name' => 'Zigbee', 'partitions' => ['zigbee_zczr_4mb', 'zigbee_zczr_8mb_ota', '../zla']],
            'SUPLA_RGBW' => ['name' => 'RGBW'],
        ]]);

        self::assertSame(['SUPLA_ZIGBEE' => ['zigbee_zczr_4mb', 'zigbee_zczr_8mb_ota']], $rules->rules());
        self::assertTrue($rules->allows('SUPLA_ZIGBEE', 'Partitions=zigbee_zczr_4mb'));
        self::assertTrue($rules->allows('SUPLA_ZIGBEE', 'esp32:esp32:esp32c6:ZigbeeMode=zczr,Partitions=zigbee_zczr_8mb_ota'));
        self::assertFalse($rules->allows('SUPLA_ZIGBEE', 'PartitionScheme=min_spiffs'));
        self::assertFalse($rules->allows('SUPLA_ZIGBEE', 'esp32:esp32:esp32c6:PartitionScheme=min_spiffs'));
        self::assertTrue($rules->allows('SUPLA_RGBW', 'PartitionScheme=min_spiffs'), 'opcja bez pola — każda pamięć');
        self::assertSame(['SUPLA_ZIGBEE'], $rules->unsupported(['SUPLA_RGBW', 'SUPLA_ZIGBEE'], 'esp32:esp32:esp32c6:PartitionScheme=min_spiffs'));
    }

    public function testRegulyDomyslneBezPolaWBuilderYaml(): void
    {
        $defaults = PartitionRules::fromConfig(['OTHER' => ['SUPLA_ZIGBEE' => ['name' => 'Zigbee']]]);

        self::assertSame(PartitionRules::DEFAULTS, $defaults->rules());
        self::assertFalse($defaults->allows('SUPLA_ZIGBEE', 'PartitionScheme=min_spiffs'));
        // Pole w dowolnej opcji — builder.yaml decyduje sam, bez reguł domyślnych
        $own = PartitionRules::fromConfig(['OTHER' => ['SUPLA_INNA' => ['partitions' => ['inna']], 'SUPLA_ZIGBEE' => []]]);
        self::assertTrue($own->allows('SUPLA_ZIGBEE', 'PartitionScheme=min_spiffs'));
    }
}
