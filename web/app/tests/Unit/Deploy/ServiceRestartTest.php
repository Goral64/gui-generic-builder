<?php

declare(strict_types=1);

namespace Tests\Unit\Deploy;

use App\Deploy\ServiceRestart;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ServiceRestartTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-service-restart-test-' . uniqid();
        mkdir($this->dir . '/runtime', 0o777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testRequestWritesIdAndActorReadableByShell(): void
    {
        $restart = new ServiceRestart($this->dir);
        self::assertNull($restart->pendingSince());

        $id = $restart->request("admin\nfałszywa=linia");

        $content = (string) file_get_contents($this->dir . '/runtime/' . ServiceRestart::REQUEST_FILE);
        self::assertMatchesRegularExpression('/^\d{8}-\d{6}-[0-9a-f]{6}$/', $id);
        self::assertSame("id={$id}\nactor=admin fałszywa=linia\n", $content);
        self::assertNotNull($restart->pendingSince());
    }

    public function testTakeResultRemovesMatchingRequest(): void
    {
        $restart = new ServiceRestart($this->dir);
        $id = $restart->request('admin');
        $runtime = $this->dir . '/runtime/';
        file_put_contents($runtime . ServiceRestart::RESULT_FILE, "id={$id}\nactor=admin\nok=1\nreason=panel\nstarted=100\nfinished=130\nmessage=usługi zrestartowane\n");
        file_put_contents($runtime . ServiceRestart::LOG_FILE, "linia 1\nlinia 2\n");

        $result = $restart->takeResult();

        self::assertSame([
            'id' => $id,
            'actor' => 'admin',
            'ok' => true,
            'reason' => 'panel',
            'message' => 'usługi zrestartowane',
            'duration_ms' => 30000,
            'log' => "linia 1\nlinia 2",
        ], $result);
        self::assertFileDoesNotExist($runtime . ServiceRestart::RESULT_FILE);
        self::assertFileDoesNotExist($runtime . ServiceRestart::REQUEST_FILE);
        self::assertNull($restart->takeResult());
    }

    public function testWatchdogResultKeepsPanelRequest(): void
    {
        $restart = new ServiceRestart($this->dir);
        $restart->request('admin');
        file_put_contents($this->dir . '/runtime/' . ServiceRestart::RESULT_FILE, "id=\nactor=strażnik\nok=0\nreason=scheduler nie odpowiada\nstarted=100\nfinished=90\nmessage=błąd\n");

        $result = $restart->takeResult();

        self::assertNotNull($result);
        self::assertFalse($result['ok']);
        self::assertSame(0, $result['duration_ms']);
        self::assertNotNull($restart->pendingSince());
    }
}
