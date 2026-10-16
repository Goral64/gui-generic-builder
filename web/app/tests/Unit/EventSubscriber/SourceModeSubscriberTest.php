<?php

declare(strict_types=1);

namespace Tests\Unit\EventSubscriber;

use App\EventSubscriber\SourceModeSubscriber;
use App\Settings\SecretCipher;
use App\Settings\Section\GithubSettings;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Stałe TEST i FORK są globalne (punkty wejścia public/*.php) — każdy test w osobnym procesie.
 * Ustawienia bez bazy — ze zmiennych środowiskowych (GITHUB_GG…), katalog danych tymczasowy.
 */
final class SourceModeSubscriberTest extends TestCase
{
    private string $dataDir = '';

    protected function setUp(): void
    {
        $this->dataDir = sys_get_temp_dir() . '/ggb-tryby-' . uniqid();
        mkdir($this->dataDir . '/github', 0777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dataDir));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPustaGalazTestowaDaje404(): void
    {
        \define('TEST', true);
        $_SERVER['GITHUB_GG_BRANCH_TEST'] = '';

        $this->expectException(NotFoundHttpException::class);
        $this->subscriber()->onRequest($this->event('/test/'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testUstawionaGalazUsuwaPrzedrostek(): void
    {
        \define('TEST', true);
        $_SERVER['GITHUB_GG'] = 'https://github.com/krycha88/GUI-Generic';
        $_SERVER['GITHUB_GG_BRANCH_TEST'] = 'devloop';
        $this->clone('gg-test');

        $event = $this->event('/test/firmware?hash=abc');
        $this->subscriber()->onRequest($event);

        self::assertSame('/firmware', $event->getRequest()->getPathInfo());
        self::assertSame('abc', $event->getRequest()->query->get('hash'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testForkBezRepozytoriumDaje404(): void
    {
        \define('FORK', true);
        $_SERVER['GITHUB_GG_FORK'] = '';
        $_SERVER['GITHUB_GG_FORK_BRANCH'] = 'master';

        $this->expectException(NotFoundHttpException::class);
        $this->subscriber()->onRequest($this->event('/fork/'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testForkTestowyUsuwaSwojPrzedrostek(): void
    {
        \define('TEST', true);
        \define('FORK', true);
        $_SERVER['GITHUB_GG_FORK'] = 'https://github.com/Goral64/GUI-Generic';
        $_SERVER['GITHUB_GG_FORK_BRANCH_TEST'] = 'develop';
        $this->clone('gg-fork-test');

        $event = $this->event('/fork-test/?guid=abc');
        $this->subscriber()->onRequest($event);

        self::assertSame('/', $event->getRequest()->getPathInfo());
        self::assertSame('abc', $event->getRequest()->query->get('guid'));
        self::assertFalse($event->hasResponse());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testForkBezSklonowanegoRepozytoriumDaje503(): void
    {
        \define('FORK', true);
        $_SERVER['GITHUB_GG_FORK'] = 'https://github.com/Goral64/GUI-Generic';
        $_SERVER['GITHUB_GG_FORK_BRANCH'] = 'master';

        $event = $this->event('/fork/');
        $this->subscriber()->onRequest($event);

        self::assertTrue($event->hasResponse());
        self::assertSame(503, $event->getResponse()->getStatusCode());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTrybGlownyBezZmian(): void
    {
        \define('TEST', false);
        $_SERVER['GITHUB_GG'] = '';

        $event = $this->event('/firmware');
        $this->subscriber()->onRequest($event);

        self::assertSame('/firmware', $event->getRequest()->getPathInfo());
        self::assertFalse($event->hasResponse());
    }

    private function clone(string $directory): void
    {
        mkdir($this->dataDir . '/github/' . $directory . '/.git', 0777, true);
    }

    private function subscriber(): SourceModeSubscriber
    {
        return new SourceModeSubscriber(
            new SettingsProvider(null, new SettingsCatalog([new GithubSettings()]), new SecretCipher(SecretCipher::generateKey())),
            $this->dataDir,
        );
    }

    private function event(string $uri): RequestEvent
    {
        $kernel = $this->createStub(HttpKernelInterface::class);

        return new RequestEvent($kernel, Request::create($uri), HttpKernelInterface::MAIN_REQUEST);
    }
}
