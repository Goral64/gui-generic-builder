<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\DeviceAccessCheck;
use App\Monitoring\DeviceAccessProbe;
use App\Notification\AdminNotifier;
use App\Notification\MailSubject;
use App\Notification\MailTransportFactory;
use App\Settings\SecretCipher;
use App\Settings\Section\BuilderSettings;
use App\Settings\Section\MailSettings;
use App\Settings\Section\MonitoringSettings;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsProvider;
use App\State\StateStore;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;

final class DeviceAccessCheckTest extends TestCase
{
    private const START = 1_800_000_000;

    /** @var array<string, string> problemy według protokołu */
    private array $problems = [];

    private bool $mailWorks = true;

    /** @var list<string> */
    private array $sent = [];

    public function testPowiadomieniePoDrugimNieudanymSprawdzeniuRazNaDobe(): void
    {
        $check = $this->check();
        $this->problems = ['http' => 'brak połączenia'];

        $result = $check->run(self::START);
        self::assertNotNull($result);
        self::assertFalse($result['ok']);
        self::assertStringContainsString('http://builder.przyklad.pl/ (ESP8266/ESP8285): brak połączenia', $result['message']);
        self::assertCount(0, $this->sent, 'pojedyncza przerwa (wdrożenie) bez powiadomienia');

        $check->run(self::START + 900);
        $check->run(self::START + 1800);
        self::assertCount(1, $this->sent);

        $check->run(self::START + 900 + 86400);
        self::assertCount(2, $this->sent, 'przypomnienie po dobie');
        self::assertSame(self::START, $check->last()['since'] ?? null);

        $this->problems = [];
        $check->run(self::START + 90000);
        $result = $check->run(self::START + 90900);
        self::assertCount(3, $this->sent, 'jedna wiadomość o powrocie');
        self::assertStringContainsString('znowu', $this->sent[2]);
        self::assertSame(['ok' => true, 'message' => 'builder.przyklad.pl: http i https odpowiadają'], $result);
    }

    public function testNieudanaWysylkaJestPonawiana(): void
    {
        $check = $this->check();
        $this->problems = ['http' => 'brak połączenia'];
        $this->mailWorks = false;
        $check->run(self::START);
        $check->run(self::START + 900);
        $this->mailWorks = true;
        $check->run(self::START + 1800);

        self::assertCount(1, $this->sent);
    }

    public function testKrotkaPrzerwaBezWiadomosci(): void
    {
        $check = $this->check();
        $this->problems = ['http' => 'brak połączenia', 'https' => 'brak połączenia'];
        $check->run(self::START);
        $this->problems = [];
        $check->run(self::START + 900);

        self::assertSame([], $this->sent);
    }

    public function testPustyAdresIPrzerwaTechnicznaWylaczajaSprawdzanie(): void
    {
        self::assertNull($this->check(host: '')->run());
        self::assertNull($this->check(maintenance: '1')->run());
    }

    #[DataProvider('odpowiedzi')]
    public function testOcenaOdpowiedzi(string $status, string $body, ?string $expected): void
    {
        $problem = DeviceAccessProbe::verify($status, $body);
        if ($expected === null) {
            self::assertNull($problem);
        } else {
            self::assertStringContainsString($expected, (string) $problem);
        }
    }

    /**
     * @return iterable<string, array{string, string, string|null}>
     */
    public static function odpowiedzi(): iterable
    {
        yield 'builder' => ['HTTP/1.1 200 OK', 'UNKNOWN', null];
        yield 'bez źródeł' => ['HTTP/1.1 200 OK', 'NONE', null];
        yield 'przekierowanie na https' => ['HTTP/1.1 301 Moved Permanently', '', 'przekierowanie'];
        yield 'błąd pośrednika' => ['HTTP/1.1 502 Bad Gateway', '', '502'];
        yield 'obca strona' => ['HTTP/1.1 200 OK', '<html></html>', 'nieoczekiwana'];
    }

    private function check(string $host = 'builder.przyklad.pl', string $maintenance = '0'): DeviceAccessCheck
    {
        $probe = $this->createStub(DeviceAccessProbe::class);
        $probe->method('problem')->willReturnCallback(fn(string $scheme): ?string => $this->problems[$scheme] ?? null);

        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturnCallback(function (Email $email): null {
            if (!$this->mailWorks) {
                throw new TransportException('Połączenie odrzucone');
            }
            $this->sent[] = (string) $email->getSubject();

            return null;
        });
        $transports = $this->createStub(MailTransportFactory::class);
        $transports->method('fromDsn')->willReturn($transport);

        $rows = [];
        foreach (['mail.from' => 'b@przyklad.pl', 'mail.admin' => 'a@przyklad.pl', 'monitoring.device_host' => $host, 'builder.maintenance' => $maintenance] as $name => $value) {
            $rows[] = ['name' => $name, 'value' => $value, 'encrypted' => 0];
        }
        $database = $this->createStub(Connection::class);
        $database->method('fetchAllAssociative')->willReturn($rows);
        $settings = new SettingsProvider(
            $database,
            new SettingsCatalog([new MailSettings(), new MonitoringSettings(), new BuilderSettings()]),
            new SecretCipher(SecretCipher::generateKey()),
        );

        $state = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $state->executeStatement('CREATE TABLE app_state (name VARCHAR(64) NOT NULL PRIMARY KEY, data TEXT NOT NULL, updated_at DATETIME NOT NULL)');

        return new DeviceAccessCheck(
            $probe,
            new StateStore($state, ''),
            $settings,
            new AdminNotifier($transports, $settings, new MailSubject($settings, 'ggb'), new NullLogger()),
        );
    }
}
