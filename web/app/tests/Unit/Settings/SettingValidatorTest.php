<?php

declare(strict_types=1);

namespace Tests\Unit\Settings;

use App\Settings\InvalidSettingValueException;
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
}
