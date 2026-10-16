<?php

/**
 * GUI-Generic Builder
 * BuilderFileTest.php — plik opisu opcji: builder.yaml albo builder.json, konwersja i zgodność ze schematem
 * @author Goral64
 */

declare(strict_types=1);

namespace Tests\Unit\Sources;

use App\Sources\BuilderFile;
use JsonSchema\Validator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class BuilderFileTest extends TestCase
{
    private const JSON = '{"version": "26.09.24", "Opis struktury": {"x": "y"}, "BOARDS": {"esp8266": {}, "esp32": {"fqbn": "esp32:esp32:d32"}},'
        . ' "BASIC": {"SUPLA_RELAY": {"name": "Przekaźniki", "defOn": true, "depRel": ["SUPLA_X"], "en": {"name": "Relays"}}},'
        . ' "SECTIONS": {"BASIC": {"pl": "Podstawowe"}}}';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-builder-file-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testYamlIJsonDajaTeSamaTablice(): void
    {
        $fromJson = BuilderFile::parse(self::JSON, 'builder.json');
        self::assertIsArray($fromJson);
        unset($fromJson[BuilderFile::LEGACY_DESCRIPTION]);

        self::assertSame($fromJson, BuilderFile::parse(BuilderFile::toYaml($fromJson), 'builder.yaml'));
        self::assertIsArray($fromJson['BASIC']);
        self::assertSame(['SUPLA_RELAY'], array_keys($fromJson['BASIC']), 'kolejność zachowana');
    }

    public function testBuilderYmlMaPierwszenstwo(): void
    {
        file_put_contents($this->dir . '/builder.json', '{"version": "1"}');
        self::assertSame(BuilderFile::JSON, BuilderFile::nameIn($this->dir));
        self::assertSame('1', BuilderFile::fromDir($this->dir)['version'] ?? null);

        file_put_contents($this->dir . '/builder.yaml', "version: '2'\n");
        self::assertSame(BuilderFile::YAML, BuilderFile::nameIn($this->dir));
        self::assertSame('2', BuilderFile::fromDir($this->dir)['version'] ?? null);
    }

    public function testBladSkladniDajeNull(): void
    {
        self::assertNull(BuilderFile::parse("version: '1\n  zły: [", 'builder.yaml'));
        self::assertNull(BuilderFile::parse('{"version": ', 'builder.json'));
        self::assertNull(BuilderFile::parse('', 'builder.yaml'));
        self::assertNull(BuilderFile::fromDir($this->dir), 'brak pliku');
    }

    public function testKonwersjaWersjaWCudzyslowieIPusteMapy(): void
    {
        $yaml = BuilderFile::toYaml(['version' => '26.09', 'BOARDS' => ['esp8266' => []]]);

        self::assertStringStartsWith('# yaml-language-server: $schema=./builder.schema.json', $yaml);
        self::assertStringContainsString("version: '26.09'", $yaml);
        self::assertStringContainsString('esp8266: {}', $yaml);
        self::assertSame('26.09', BuilderFile::parse($yaml, 'builder.yaml')['version'] ?? null, '26.09 zostaje tekstem');
        self::assertStringNotContainsString(BuilderFile::LEGACY_DESCRIPTION, BuilderFile::toYaml([BuilderFile::LEGACY_DESCRIPTION => [], 'version' => '1']));
    }

    public function testPrzykladowyPlikZgodnyZeSchematem(): void
    {
        self::assertSame([], $this->schemaErrors(Yaml::parseFile(__DIR__ . '/../../Fixtures/builder.yaml', Yaml::PARSE_OBJECT_FOR_MAP)));
    }

    public function testSchematWykrywaLiterowkeINieznanyUklad(): void
    {
        $data = Yaml::parse("version: '1'\nBOARDS:\n  esp99: {}\nBASIC:\n  SUPLA_RELAY:\n    name: X\n    defon: true\n", Yaml::PARSE_OBJECT_FOR_MAP);
        $errors = implode(' | ', $this->schemaErrors($data));

        self::assertStringContainsString('BOARDS', $errors, 'nieznany układ');
        self::assertStringContainsString('defon', $errors, 'literówka w nazwie pola');
    }

    public function testSchematSekcjiPartitions(): void
    {
        $valid = Yaml::parse("version: '1'\nPARTITIONS:\n  zigbee_zczr_4mb:\n    name: Zigbee 4MB\n    soc:\n      only: [esp32c6]\n    en:\n      name: Zigbee 4MB (no OTA)\n", Yaml::PARSE_OBJECT_FOR_MAP);
        self::assertSame([], $this->schemaErrors($valid));

        $invalid = Yaml::parse("version: '1'\nPARTITIONS:\n  zla:\n    soc:\n      only: [esp99]\n", Yaml::PARSE_OBJECT_FOR_MAP);
        $errors = implode(' | ', $this->schemaErrors($invalid));
        self::assertStringContainsString('name', $errors, 'brak nazwy');
        self::assertStringContainsString('soc', $errors, 'nieznany układ');
    }

    /**
     * @return list<string>
     */
    private function schemaErrors(mixed $data): array
    {
        $validator = new Validator();
        $validator->validate($data, json_decode((string) file_get_contents(__DIR__ . '/../../../config/builder.schema.json')));
        $errors = [];
        /** @var list<array{property: string, message: string}> $reported */
        $reported = $validator->getErrors();
        foreach ($reported as $error) {
            $errors[] = $error['property'] . ': ' . $error['message'];
        }

        return $errors;
    }
}
