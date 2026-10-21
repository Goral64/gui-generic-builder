<?php

declare(strict_types=1);

namespace Tests\Unit\Deploy;

use App\Deploy\AutoUpdate;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class AutoUpdateTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-auto-update-test-' . uniqid();
        mkdir($this->dir . '/runtime', 0o777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testRunnerAliveOnlyWithFreshMarker(): void
    {
        $update = new AutoUpdate($this->dir);
        self::assertFalse($update->runnerAlive());

        $marker = $this->dir . '/runtime/' . AutoUpdate::RUNNER_FILE;
        file_put_contents($marker, "time=1\n");
        self::assertTrue($update->runnerAlive());

        touch($marker, time() - 600);
        clearstatcache();
        self::assertFalse($update->runnerAlive());
    }

    public function testRequestWritesIdAndActorReadableByShell(): void
    {
        $id = (new AutoUpdate($this->dir))->request("admin\nfałszywa=linia");

        $content = (string) file_get_contents($this->dir . '/runtime/' . AutoUpdate::REQUEST_FILE);
        self::assertMatchesRegularExpression('/^\d{8}-\d{6}-[0-9a-f]{6}$/', $id);
        self::assertSame("id={$id}\nactor=admin fałszywa=linia\n", $content);
    }

    public function testTakeResultParsesAndRemovesFile(): void
    {
        $runtime = $this->dir . '/runtime/';
        file_put_contents($runtime . AutoUpdate::RESULT_FILE, "id=20261020-210000-abcdef\nactor=admin\nok=1\nstarted=100\nfinished=160\nmessage=wdrożono abc1234, builder 26.10.20\n");
        file_put_contents($runtime . AutoUpdate::LOG_FILE, "linia 1\nlinia 2\n");
        $update = new AutoUpdate($this->dir);

        $result = $update->takeResult();

        self::assertSame([
            'id' => '20261020-210000-abcdef',
            'actor' => 'admin',
            'ok' => true,
            'message' => 'wdrożono abc1234, builder 26.10.20',
            'duration_ms' => 60000,
            'log' => "linia 1\nlinia 2",
        ], $result);
        self::assertFileDoesNotExist($runtime . AutoUpdate::RESULT_FILE);
        self::assertNull($update->takeResult());
    }

    public function testFailedResult(): void
    {
        file_put_contents($this->dir . '/runtime/' . AutoUpdate::RESULT_FILE, "id=x\nok=0\nmessage=wdrożenie nie powiodło się\n");

        $result = (new AutoUpdate($this->dir))->takeResult();

        self::assertNotNull($result);
        self::assertFalse($result['ok']);
        self::assertSame(0, $result['duration_ms']);
        self::assertSame('', $result['log']);
    }
}
