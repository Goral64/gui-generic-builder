<?php

declare(strict_types=1);

namespace Tests\Unit\Notification;

use App\Notification\AdminNotifier;
use App\Notification\MailSubject;
use App\Notification\MailTransportFactory;
use App\Settings\SecretCipher;
use App\Settings\Section\MailSettings;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsProvider;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;

final class AdminNotifierTest extends TestCase
{
    private const KLUCZ = 'MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=';

    public function testTransportPowstajeZBiezacegoDsn(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::once())
            ->method('send')
            ->with(self::callback(static fn(Email $email): bool => $email->getTo()[0]->getAddress() === 'admin@przyklad.pl'));

        $factory = $this->createMock(MailTransportFactory::class);
        $factory->expects(self::once())
            ->method('fromDsn')
            ->with('smtps://nowy-serwer:465')
            ->willReturn($transport);

        $settings = $this->settings('smtps://nowy-serwer:465', 'admin@przyklad.pl');
        $notifier = new AdminNotifier($factory, $settings, new MailSubject($settings, 'ggb'), new NullLogger());

        self::assertTrue($notifier->notify('Temat', 'Treść'));
    }

    public function testBezOdbiorcowNicNieJestWysylane(): void
    {
        $factory = $this->createMock(MailTransportFactory::class);
        $factory->expects(self::never())->method('fromDsn');

        $settings = $this->settings('smtps://serwer:465', '');
        $notifier = new AdminNotifier($factory, $settings, new MailSubject($settings, 'ggb'), new NullLogger());

        self::assertFalse($notifier->isEnabled());
        self::assertFalse($notifier->notify('Temat', 'Treść'));
    }

    public function testBladSerweraNiePrzerywaDzialania(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->method('send')->willThrowException(new TransportException('Połączenie odrzucone'));

        $factory = $this->createMock(MailTransportFactory::class);
        $factory->method('fromDsn')->willReturn($transport);

        $settings = $this->settings('smtps://serwer:465', 'admin@przyklad.pl');
        $notifier = new AdminNotifier($factory, $settings, new MailSubject($settings, 'ggb'), new NullLogger());

        self::assertFalse($notifier->notify('Temat', 'Treść'), 'błąd wysyłki zwraca false zamiast wyjątku');
    }

    /** Ustawienia poczty jak z bazy; DSN jest sekretem, więc zapisany zaszyfrowany */
    private function settings(string $dsn, string $admin): SettingsProvider
    {
        $cipher = new SecretCipher(self::KLUCZ);
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([
            ['name' => 'mail.dsn', 'value' => $cipher->encrypt($dsn), 'encrypted' => 1],
            ['name' => 'mail.from', 'value' => 'builder@przyklad.pl', 'encrypted' => 0],
            ['name' => 'mail.admin', 'value' => $admin, 'encrypted' => 0],
            ['name' => 'mail.instance_name', 'value' => 'GGB test', 'encrypted' => 0],
        ]);

        return new SettingsProvider($connection, new SettingsCatalog([new MailSettings()]), $cipher);
    }
}
