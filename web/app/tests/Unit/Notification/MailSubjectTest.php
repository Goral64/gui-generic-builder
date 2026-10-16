<?php

declare(strict_types=1);

namespace Tests\Unit\Notification;

use App\Notification\MailSubject;
use App\Settings\SecretCipher;
use App\Settings\Section\MailSettings;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsProvider;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class MailSubjectTest extends TestCase
{
    public function testNazwaZUstawienia(): void
    {
        $subject = new MailSubject($this->settings('GGB produkcja (nowa)'), 'ggb_new');

        self::assertSame('[GGB produkcja (nowa)] Zmiana konfiguracji: mail.dsn', $subject->with('Zmiana konfiguracji: mail.dsn'));
    }

    public function testPusteUstawienieDajeNazweProjektu(): void
    {
        $subject = new MailSubject($this->settings(''), 'ggb_new');

        self::assertSame('ggb_new', $subject->instanceName());
        self::assertSame('[ggb_new] Wiadomość testowa', $subject->with('Wiadomość testowa'));
    }

    public function testBezUstawieniaIProjektuNazwaDomyslna(): void
    {
        self::assertSame('GGB', (new MailSubject($this->settings(''), null))->instanceName());
        self::assertSame('GGB', (new MailSubject($this->settings('   '), '  '))->instanceName(), 'same spacje nie są nazwą');
    }

    private function settings(string $instanceName): SettingsProvider
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([
            ['name' => 'mail.instance_name', 'value' => $instanceName, 'encrypted' => 0],
        ]);

        return new SettingsProvider($connection, new SettingsCatalog([new MailSettings()]), new SecretCipher(null));
    }
}
