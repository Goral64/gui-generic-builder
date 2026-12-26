<?php

declare(strict_types=1);

namespace Tests\Unit\Command;

use App\Command\BuildSetStatusCommand;
use App\Entity\CompileRun;
use App\Repository\CompileRunRepository;
use App\Repository\FirmwareBuildRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Service\BuildDataReader;
use App\Service\ErrorSignatureService;
use App\Service\TransientBuildErrors;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Kompilacja bez zamówienia w bazie: wpis historii zostaje zamknięty, gdy zadania nie ma już w kolejce.
 */
final class BuildSetStatusCommandTest extends TestCase
{
    private const HASH = 'c7b13de76035f92afdf44703b800c07d';

    private string $dir;
    private CompileRun $run;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-set-status-test-' . uniqid();
        mkdir($this->dir, 0o750, true);
        $this->run = new CompileRun(self::HASH);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testBezZamowieniaWpisZamknietyJakoNieznany(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester()->execute(['hash' => self::HASH]));
        self::assertSame(CompileRun::RESULT_UNKNOWN, $this->run->getResult());
    }

    public function testBezZamowieniaAleZZadaniemWKolejceWpisOtwarty(): void
    {
        file_put_contents($this->dir . '/bv1_gv1_pl_' . self::HASH . '.sh.run', '');

        $this->tester()->execute(['hash' => self::HASH]);

        self::assertTrue($this->run->isRunning());
    }

    public function testTrybTestowyNieZamykaWpisu(): void
    {
        $this->tester()->execute(['hash' => self::HASH, '--dry-run' => true]);

        self::assertTrue($this->run->isRunning());
    }

    private function tester(): CommandTester
    {
        $runs = $this->createStub(CompileRunRepository::class);
        $runs->method('findRunning')->willReturn($this->run);
        $builds = $this->createStub(FirmwareBuildRepository::class);
        $builds->method('findByHash')->willReturn(null);
        $versions = $this->createStub(FirmwareBuildVersionRepository::class);

        return new CommandTester(new BuildSetStatusCommand(
            $builds,
            $runs,
            $versions,
            new BuildDataReader($this->dir),
            new ErrorSignatureService(),
            new TransientBuildErrors($versions, $this->dir),
            $this->dir,
        ));
    }
}
