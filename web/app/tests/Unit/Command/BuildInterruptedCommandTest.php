<?php

declare(strict_types=1);

namespace Tests\Unit\Command;

use App\Command\BuildInterruptedCommand;
use App\Entity\CompileRun;
use App\Entity\FirmwareBuild;
use App\Entity\FirmwareBuildVersion;
use App\Notification\AdminNotifier;
use App\Notification\MailSubject;
use App\Notification\MailTransportFactory;
use App\Repository\CompileRunRepository;
use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Service\TransientBuildErrors;
use App\Settings\SecretCipher;
use App\Settings\Section\MailSettings;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsProvider;
use App\State\SourceVersionStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class BuildInterruptedCommandTest extends TestCase
{
    private const HASH = 'c7b13de76035f92afdf44703b800c07d';
    private const PATH = 'bv26.10.03-26.10.04.3/gvNEW26.10.05.4/pl/' . self::HASH;
    private const JOB = 'bv26.10.03-26.10.04.3_gvNEW26.10.05.4_pl_' . self::HASH;

    private string $dir;
    private CompileRun $run;
    private FirmwareBuildVersion $version;
    private FirmwareBuild $build;
    private bool $versionRemoved = false;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-interrupted-test-' . uniqid();
        mkdir($this->dir . '/code/GUI-Generic_' . self::JOB . '/src/src', 0o750, true);
        mkdir($this->dir . '/code/pio_' . self::JOB . '/.pio', 0o750, true);
        file_put_contents($this->dir . '/' . self::JOB . '.sh.run', "#!/bin/bash\n");
        $this->run = new CompileRun(self::HASH);
        $this->version = new FirmwareBuildVersion();
        $this->build = (new FirmwareBuild())->setHashUrl(self::PATH)->setStatus('building');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testPrzerwanaWracaDoKolejkiBezKataloguRoboczego(): void
    {
        $tester = new CommandTester($this->command(interrupted: 1));

        self::assertSame(Command::SUCCESS, $tester->execute(['file' => '/app_data/' . self::JOB . '.sh.run']));
        self::assertFileExists($this->dir . '/' . self::JOB . '.sh');
        self::assertFileDoesNotExist($this->dir . '/' . self::JOB . '.sh.run');
        self::assertDirectoryDoesNotExist($this->dir . '/code/GUI-Generic_' . self::JOB, 'ponowienie kopiowałoby src do src/src');
        self::assertDirectoryDoesNotExist($this->dir . '/code/pio_' . self::JOB, 'kopia źródeł PlatformIO');
        self::assertSame(CompileRun::RESULT_INTERRUPTED, $this->run->getResult());
    }

    public function testPoLimiciePonowienKompilacjaPorzucona(): void
    {
        $tester = new CommandTester($this->command(interrupted: BuildInterruptedCommand::MAX_RETRIES + 1));

        $tester->execute(['file' => self::JOB . '.sh.run']);

        self::assertFileDoesNotExist($this->dir . '/' . self::JOB . '.sh');
        self::assertFileDoesNotExist($this->dir . '/' . self::JOB . '.sh.run');
        self::assertSame('error', $this->version->getStatus());
        self::assertSame(BuildInterruptedCommand::ERROR_SIGNATURE, $this->version->getErrorSignature());
        self::assertStringContainsString('przerwana 3 razy', (string) $this->version->getErrorLog());
        self::assertSame('error', $this->build->getStatus());
    }

    public function testZrodlaWNowszejWersjiZadanieUsuniete(): void
    {
        $tester = new CommandTester($this->command(interrupted: 1, sources: 'NEW26.10.05.5'));

        $tester->execute(['file' => self::JOB . '.sh.run']);

        self::assertFileDoesNotExist($this->dir . '/' . self::JOB . '.sh');
        self::assertFileDoesNotExist($this->dir . '/' . self::JOB . '.sh.run');
        self::assertTrue($this->versionRemoved, 'następne zamówienie ma skompilować bieżące źródła');
        self::assertSame('outdated', $this->build->getStatus());
    }

    public function testZadanieZCommitemPonawianeMimoNowszychZrodel(): void
    {
        file_put_contents($this->dir . '/' . self::JOB . '.sh.run', "#!/bin/bash\nZRODLA_COMMIT=" . str_repeat('a', 40) . "\n");
        mkdir($this->dir . '/code/zrodla_' . self::JOB . '/src', 0o750, true);
        $tester = new CommandTester($this->command(interrupted: 1, sources: 'NEW26.10.05.5'));

        $tester->execute(['file' => self::JOB . '.sh.run']);

        self::assertFileExists($this->dir . '/' . self::JOB . '.sh', 'zadanie kompiluje źródła ze swojego commitu');
        self::assertFalse($this->versionRemoved);
        self::assertDirectoryDoesNotExist($this->dir . '/code/zrodla_' . self::JOB, 'kolejka rozpakuje commit od nowa');
    }

    public function testZadanieJuzZakonczoneBezZmian(): void
    {
        unlink($this->dir . '/' . self::JOB . '.sh.run');
        $tester = new CommandTester($this->command(interrupted: 0));

        self::assertSame(Command::SUCCESS, $tester->execute(['file' => self::JOB . '.sh.run']));
        self::assertTrue($this->run->isRunning());
    }

    public function testNieprawidlowaNazwaOdrzucona(): void
    {
        $tester = new CommandTester($this->command(interrupted: 0));

        self::assertSame(Command::FAILURE, $tester->execute(['file' => '../etc/passwd']));
    }

    private function command(int $interrupted, string $sources = 'NEW26.10.05.4'): BuildInterruptedCommand
    {
        $runs = $this->createMock(CompileRunRepository::class);
        $runs->method('findRunning')->willReturn($this->run);
        $runs->method('countInterrupted')->with(self::HASH, 'NEW26.10.05.4')->willReturn($interrupted);

        $builds = $this->createMock(FirmwareBuildRepository::class);
        $builds->method('findByHash')->willReturn($this->build);

        $versions = $this->createMock(FirmwareBuildVersionRepository::class);
        $versions->method('findByPath')->with(self::PATH)->willReturn($this->version);
        $versions->method('remove')->willReturnCallback(function (): void {
            $this->versionRemoved = true;
        });

        $sourceVersions = new SourceVersionStore(null, $this->dir);
        $sourceVersions->set('guiVer', $sources);

        // Bez bazy i bez mail.admin — powiadomienie wyłączone, test niczego nie wysyła
        $settings = new SettingsProvider(null, new SettingsCatalog([new MailSettings()]), new SecretCipher(SecretCipher::generateKey()));
        $notifier = new AdminNotifier(new MailTransportFactory(), $settings, new MailSubject($settings), new NullLogger());

        return new BuildInterruptedCommand(
            $runs,
            $builds,
            $versions,
            new TransientBuildErrors($versions, $this->dir),
            $sourceVersions,
            $notifier,
            $this->dir,
        );
    }
}
