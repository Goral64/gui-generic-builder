<?php

declare(strict_types=1);

namespace Tests\Unit\Settings;

use App\Settings\SecretCipher;
use App\Settings\SettingDefinition;
use App\Settings\SettingsCatalog;
use App\Settings\SettingSource;
use App\Settings\SettingsProvider;
use App\Settings\SettingsSectionInterface;
use App\Settings\SettingType;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class SettingsProviderTest extends TestCase
{
    private const ENV = 'GGB_TEST_SETTING_VALUE';

    protected function tearDown(): void
    {
        unset($_SERVER[self::ENV], $_ENV[self::ENV]);
    }

    public function testFallsBackToEnvironmentThenDefault(): void
    {
        $provider = new SettingsProvider(null, self::catalog(), new SecretCipher(null));

        self::assertSame('domyślna', $provider->get('test.value'));
        self::assertSame(SettingSource::Default, $provider->source('test.value'));

        $_SERVER[self::ENV] = 'ze-środowiska';
        $provider->reset();
        self::assertSame('ze-środowiska', $provider->get('test.value'));
        self::assertSame(SettingSource::Environment, $provider->source('test.value'));
    }

    public function testDatabaseRowHasPriorityEvenWhenEmpty(): void
    {
        $_SERVER[self::ENV] = 'ze-środowiska';
        $provider = new SettingsProvider($this->connection([
            ['name' => 'test.value', 'value' => '', 'encrypted' => 0],
            ['name' => 'test.flag', 'value' => '1', 'encrypted' => 0],
        ]), self::catalog(), new SecretCipher(null));

        self::assertSame('', $provider->get('test.value'));
        self::assertSame(SettingSource::Database, $provider->source('test.value'));
        self::assertTrue($provider->getBool('test.flag'));
        self::assertTrue($provider->isDatabaseAvailable());
    }

    public function testDecryptsSecretsAndReportsUnreadableOnes(): void
    {
        $cipher = new SecretCipher(SecretCipher::generateKey());
        $foreign = (new SecretCipher(SecretCipher::generateKey()))->encrypt('obcy');
        $provider = new SettingsProvider($this->connection([
            ['name' => 'test.secret', 'value' => $cipher->encrypt('tajne'), 'encrypted' => 1],
            ['name' => 'test.value', 'value' => $foreign, 'encrypted' => 1],
        ]), self::catalog(), $cipher);

        self::assertSame('tajne', $provider->get('test.secret'));
        self::assertSame('domyślna', $provider->get('test.value'));
        self::assertArrayHasKey('test.value', $provider->problems());
    }

    public function testUnavailableDatabaseUsesEnvironment(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willThrowException(new \RuntimeException('brak tabeli'));
        $_SERVER[self::ENV] = 'ze-środowiska';
        $provider = new SettingsProvider($connection, self::catalog(), new SecretCipher(null));

        self::assertSame('ze-środowiska', $provider->get('test.value'));
        self::assertFalse($provider->isDatabaseAvailable());
    }

    public function testSecretIgnoresEnvironment(): void
    {
        $_SERVER['GGB_TEST_SECRET'] = 'ze-środowiska';
        $provider = new SettingsProvider(null, self::catalog(), new SecretCipher(null));

        self::assertSame('', $provider->get('test.secret'));
        self::assertSame(SettingSource::Default, $provider->source('test.secret'));
        self::assertSame('ze-środowiska', $provider->envValue(self::catalog()->get('test.secret')));
        unset($_SERVER['GGB_TEST_SECRET']);
    }

    public function testReportsMissingRequiredValue(): void
    {
        $provider = new SettingsProvider(null, self::catalog(), new SecretCipher(null));

        self::assertArrayHasKey('test.required', $provider->problems());
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function connection(array $rows): Connection
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn($rows);

        return $connection;
    }

    private static function catalog(): SettingsCatalog
    {
        return new SettingsCatalog([new class implements SettingsSectionInterface {
            public function getGroup(): string
            {
                return 'test';
            }

            public function getPosition(): int
            {
                return 1;
            }

            public function getLabel(): string
            {
                return 'Test';
            }

            public function getDefinitions(): array
            {
                return [
                    new SettingDefinition('test.value', 'Wartość', default: 'domyślna', envVar: 'GGB_TEST_SETTING_VALUE'),
                    new SettingDefinition('test.flag', 'Przełącznik', SettingType::Boolean, '0'),
                    new SettingDefinition('test.secret', 'Sekret', secret: true, envVar: 'GGB_TEST_SECRET'),
                    new SettingDefinition('test.required', 'Wymagane', required: true),
                ];
            }
        }]);
    }
}
