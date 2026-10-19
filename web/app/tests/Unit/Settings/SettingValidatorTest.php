<?php

declare(strict_types=1);

namespace Tests\Unit\Settings;

use App\Settings\InvalidSettingValueException;
use App\Settings\Section\CompileSettings;
use App\Settings\SettingDefinition;
use App\Settings\SettingType;
use App\Settings\SettingValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SettingValidatorTest extends TestCase
{
    /**
     * @return iterable<string, array{SettingDefinition, string, string}>
     */
    public static function validValues(): iterable
    {
        yield 'boolean tak' => [new SettingDefinition('a.b', 'x', SettingType::Boolean), ' Tak ', '1'];
        yield 'boolean pusty' => [new SettingDefinition('a.b', 'x', SettingType::Boolean), '', '0'];
        yield 'lista adresów' => [new SettingDefinition('a.b', 'x', SettingType::EmailList), 'a@b.pl , c@localhost', 'a@b.pl,c@localhost'];
        yield 'liczba w zakresie' => [new SettingDefinition('a.b', 'x', SettingType::Integer, min: 1, max: 5), '5', '5'];
        yield 'cron' => [new SettingDefinition('a.b', 'x', SettingType::Cron), '*/15 2 * * 1-5', '*/15 2 * * 1-5'];
        yield 'gałąź' => [new SettingDefinition('a.b', 'x', SettingType::Branch), 'feature/nowa-1.2', 'feature/nowa-1.2'];
        yield 'url' => [new SettingDefinition('a.b', 'x', SettingType::Url), 'https://github.com/a/b.git', 'https://github.com/a/b.git'];
        yield 'dsn' => [new SettingDefinition('a.b', 'x', SettingType::Dsn), 'smtps://u:p@host:465', 'smtps://u:p@host:465'];
        yield 'pusty niewymagany' => [new SettingDefinition('a.b', 'x', SettingType::Url), '  ', ''];
        yield 'wzorzec' => [new SettingDefinition('a.b', 'x', pattern: '/^\d+\.\d+$/'), '26.03', '26.03'];
    }

    #[DataProvider('validValues')]
    public function testNormalizesValidValues(SettingDefinition $definition, string $input, string $expected): void
    {
        self::assertSame($expected, (new SettingValidator())->normalize($definition, $input));
    }

    /**
     * @return iterable<string, array{SettingDefinition, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'boolean' => [new SettingDefinition('a.b', 'x', SettingType::Boolean), 'może'];
        yield 'wymagany' => [new SettingDefinition('a.b', 'x', required: true), ''];
        yield 'liczba poniżej minimum' => [new SettingDefinition('a.b', 'x', SettingType::Integer, min: 60), '59'];
        yield 'liczba ujemna' => [new SettingDefinition('a.b', 'x', SettingType::Integer), '-1'];
        yield 'cron z czterema polami' => [new SettingDefinition('a.b', 'x', SettingType::Cron), '* * * *'];
        yield 'gałąź od myślnika' => [new SettingDefinition('a.b', 'x', SettingType::Branch), '-main'];
        yield 'url http' => [new SettingDefinition('a.b', 'x', SettingType::Url), 'http://github.com/a'];
        yield 'e-mail' => [new SettingDefinition('a.b', 'x', SettingType::Email), 'brak-malpy'];
        yield 'lista z błędnym adresem' => [new SettingDefinition('a.b', 'x', SettingType::EmailList), 'a@b.pl,zly'];
        yield 'wzorzec' => [new SettingDefinition('a.b', 'x', pattern: '/^\d+\.\d+$/'), '6'];
    }

    #[DataProvider('invalidValues')]
    public function testRejectsInvalidValues(SettingDefinition $definition, string $input): void
    {
        $this->expectException(InvalidSettingValueException::class);
        (new SettingValidator())->normalize($definition, $input);
    }

    /**
     * Host buildera dla firmware (compile.builder_host) — trafia do polecenia kompilacji i do bufora hosta 64 B w firmware.
     *
     * @return iterable<string, array{string, bool}>
     */
    public static function builderHosts(): iterable
    {
        yield 'produkcja' => ['gui-generic-builder-new.supla.io', true];
        yield 'test' => ['gui-generic-builder.goral.me', true];
        yield 'port' => ['localhost:8017', true];
        yield 'adres IP' => ['192.0.2.10:8017', true];
        yield '63 znaki' => [str_repeat('a', 63), true];
        yield '64 znaki' => [str_repeat('a', 64), false];
        yield 'z protokołem' => ['http://gui-generic-builder-new.supla.io', false];
        yield 'z ukośnikiem' => ['localhost:8017/', false];
        yield 'podkatalog' => ['host.pl/ggb', false];
        yield 'cudzysłów' => ['a"b', false];
        yield 'podstawienie powłoki' => ['$(id)', false];
        yield 'spacja w środku' => ['a b', false];
    }

    #[DataProvider('builderHosts')]
    public function testBuilderHost(string $value, bool $valid): void
    {
        $definition = null;
        foreach ((new CompileSettings())->getDefinitions() as $candidate) {
            if ($candidate->key === 'compile.builder_host') {
                $definition = $candidate;
            }
        }
        self::assertNotNull($definition);
        if (!$valid) {
            $this->expectException(InvalidSettingValueException::class);
        }
        self::assertSame($value, (new SettingValidator())->normalize($definition, $value));
    }
}
