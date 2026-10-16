<?php

declare(strict_types=1);

namespace Tests\Unit\Command;

use App\Command\GuiUpdateRecordCommand;
use App\Entity\GuiUpdate;
use App\Notification\AdminNotifier;
use App\Notification\MailSubject;
use App\Notification\MailTransportFactory;
use App\Repository\GuiUpdateRepository;
use App\Settings\SecretCipher;
use App\Settings\Section\MailSettings;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsProvider;
use App\State\SourceVersionStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Tester\CommandTester;

final class GuiUpdateRecordCommandTest extends TestCase
{
    private string $dir;

    /** @var list<GuiUpdate> */
    private array $saved = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-gui-update-test-' . uniqid();
        mkdir($this->dir, 0o750, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testNieudanaAktualizacjaPrzywracaPoprzedniaWersje(): void
    {
        $versions = new SourceVersionStore(null, $this->dir);
        // Config\Version zapisał nową wersję w chwili zlecenia aktualizacji
        $versions->set('guiVer', '26.09.01');

        $tester = new CommandTester($this->command($versions));
        $tester->execute([
            'instance' => 'guiVer',
            '--exit-code' => '1',
            '--output' => "GUI: 26.09.01 => 26.07.02a\nAktualizacja kodu GUI-Generic nie powiodła się, przywracam poprzednią wersję...",
        ]);

        self::assertSame('26.07.02a', $versions->get('guiVer'), 'wraca wersja sprzed aktualizacji — kolejne sprawdzenie ją ponowi');
        self::assertCount(1, $this->saved);
        self::assertTrue($this->saved[0]->isFailed());
    }

    public function testNieudanaAktualizacjaPrzywracaWersjeBuilderJson(): void
    {
        $versions = new SourceVersionStore(null, $this->dir);
        $versions->set('guiVerTest', '26.09.23');
        $versions->set('jsonVerTest', '6.1.1');

        (new CommandTester($this->command($versions)))->execute([
            'instance' => 'guiVerTest',
            '--exit-code' => '1',
            '--output' => "GUI (test): 26.09.23 => 26.09.23\nJSON (test): 6.1.1 => 6.1.0\nAktualizacja kodu GUI-Generic nie powiodła się",
        ]);

        self::assertSame('6.1.0', $versions->get('jsonVerTest'));
        self::assertSame('26.09.23', $versions->get('guiVerTest'));
    }

    public function testUdanaAktualizacjaNieZmieniaWersji(): void
    {
        $versions = new SourceVersionStore(null, $this->dir);
        $versions->set('guiVer', '26.09.01');

        (new CommandTester($this->command($versions)))->execute([
            'instance' => 'guiVer',
            '--output' => "GUI: 26.09.01 => 26.07.02a\nKod GUI-Generic zaktualizowany: b9a7af3f Poprawa",
        ]);

        self::assertSame('26.09.01', $versions->get('guiVer'));
    }

    public function testNieznanaInstancjaBezZmianWersji(): void
    {
        $versions = new SourceVersionStore(null, $this->dir);

        (new CommandTester($this->command($versions)))->execute([
            'instance' => 'obca',
            '--exit-code' => '1',
            '--output' => 'GUI: 26.09.01 => 26.07.02a',
        ]);

        self::assertNull($versions->get('obca'));
    }

    private function command(SourceVersionStore $versions): GuiUpdateRecordCommand
    {
        $repository = $this->createMock(GuiUpdateRepository::class);
        $repository->method('save')->willReturnCallback(function (GuiUpdate $update): void {
            $this->saved[] = $update;
        });

        // Bez bazy i bez mail.admin — powiadomienie wyłączone, test niczego nie wysyła
        $settings = new SettingsProvider(null, new SettingsCatalog([new MailSettings()]), new SecretCipher(SecretCipher::generateKey()));
        $notifier = new AdminNotifier(new MailTransportFactory(), $settings, new MailSubject($settings), new NullLogger());

        return new GuiUpdateRecordCommand($repository, $notifier, $versions);
    }
}
