<?php

declare(strict_types=1);

namespace Tests\Unit\Sources;

use App\Arduino\ArduinoCli;
use App\Builder\BuilderVersion;
use App\Settings\SecretCipher;
use App\Settings\Section\BuilderSettings;
use App\Settings\Section\GithubSettings;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsProvider;
use App\Sources\SourceIdentity;
use App\Sources\SourceMode;
use App\Sources\SourcesSync;
use App\Sources\SourceUnavailablePage;
use App\State\SourceVersionStore;
use App\State\StateStore;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class SourcesSyncTest extends TestCase
{
    private const ENV = [
        'GITHUB_GG' => 'https://github.com/autor/GUI-Generic.git',
        'GITHUB_GG_BRANCH' => 'main',
        'GITHUB_GG_BRANCH_TEST' => 'devloop',
        'GITHUB_GG_FORK' => 'https://github.com/fork/GUI-Generic',
        'GITHUB_GG_FORK_BRANCH' => 'master',
        'GITHUB_GG_FORK_BRANCH_TEST' => '',
    ];

    protected function setUp(): void
    {
        foreach (self::ENV as $name => $value) {
            $_SERVER[$name] = $value;
        }
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::ENV) as $name) {
            unset($_SERVER[$name]);
        }
    }

    public function testTargetsUseTokenOfTheirRepository(): void
    {
        // Sekrety tylko z bazy — tokeny jako zaszyfrowane wiersze tabeli settings
        $cipher = new SecretCipher(SecretCipher::generateKey());
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([
            ['name' => 'github.token', 'value' => $cipher->encrypt('token-glowny'), 'encrypted' => 1],
            ['name' => 'github.fork_token', 'value' => $cipher->encrypt('token-forka'), 'encrypted' => 1],
        ]);
        $provider = new SettingsProvider($connection, new SettingsCatalog([new GithubSettings()]), $cipher);
        $targets = (new SourcesSync($provider, new ArduinoCli('ggb'), new StateStore(null, '/app_data'), new SourceVersionStore(null, '/app_data'), '/app_data'))->targets();

        $byName = [];
        foreach ($targets as $target) {
            $byName[$target->name] = $target;
        }

        self::assertSame('token-glowny', $byName['gg']->token);
        self::assertSame('token-glowny', $byName['gg-test']->token);
        self::assertSame('devloop', $byName['gg-test']->branch);
        self::assertSame('token-forka', $byName['gg-fork']->token);
        self::assertSame('https://token-forka@github.com/fork/GUI-Generic', $byName['gg-fork']->cloneUrl());
        self::assertFalse($byName['gg-fork-test']->isEnabled());
    }

    public function testUsuniecieZrodlaCzekaNaZadaniaWKolejce(): void
    {
        // Wszystkie tryby wyłączone — synchronizacja nie uruchamia gita, tylko usuwa katalogi
        $_SERVER['GITHUB_GG'] = '';
        $_SERVER['GITHUB_GG_FORK'] = '';
        $dataDir = sys_get_temp_dir() . '/ggb-zrodla-' . uniqid();
        mkdir($dataDir . '/github/gg-fork-test/.git', 0777, true);
        mkdir($dataDir . '/code', 0777, true);
        symlink($dataDir . '/github/gg-fork-test/lib', $dataDir . '/code/lib-fork-test');
        $job = $dataDir . '/fork-test_bv6.1_gv26.09.23_pl_5582a9baeab1f9eb5dd69f2f9ee4dedf.sh.run';
        touch($job);
        // Zadanie innego trybu nie wstrzymuje usunięcia forka testowego
        touch($dataDir . '/fork_bv6.1_gv26.09.23_pl_23d62b9d0898c1c6213b347a8f72613f.sh');

        try {
            $sync = new SourcesSync($this->provider(), new ArduinoCli('ggb'), new StateStore($this->createStub(Connection::class), $dataDir), new SourceVersionStore(null, $dataDir), $dataDir);

            $report = $sync->sync('test');
            self::assertDirectoryExists($dataDir . '/github/gg-fork-test');
            self::assertTrue(is_link($dataDir . '/code/lib-fork-test'));
            self::assertStringStartsWith(SourcesSync::POSTPONED, $this->message($report->toArray(), 'gg-fork-test'));
            self::assertSame('test', $sync->pendingRequest(), 'kolejna próba zlecona');

            // Po końcu zadania kolejna synchronizacja usuwa katalog i dowiązanie
            unlink($job);
            $sync->takeRequest();
            $sync->sync('test');
            self::assertDirectoryDoesNotExist($dataDir . '/github/gg-fork-test');
            self::assertFalse(is_link($dataDir . '/code/lib-fork-test'));
            self::assertNull($sync->pendingRequest());
        } finally {
            exec('rm -rf ' . escapeshellarg($dataDir));
        }
    }

    public function testTrybGlownyAktualizujeSieTylkoPrzyZmianieWersji(): void
    {
        $dataDir = sys_get_temp_dir() . '/ggb-zrodla-' . uniqid();
        $work = $dataDir . '/work';
        mkdir($work, 0777, true);
        $_SERVER['GITHUB_GG'] = $dataDir . '/origin.git';
        $_SERVER['GITHUB_GG_FORK'] = '';
        $git = static function (string ...$args) use ($work): string {
            exec('git -C ' . escapeshellarg($work) . ' -c user.name=t -c user.email=t@t '
                . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1', $out, $code);
            self::assertSame(0, $code, implode("\n", $out));

            return implode("\n", $out);
        };
        $commit = static function (string $gui, string $builder, string $note) use ($git, $work): string {
            file_put_contents($work . '/platformio.ini', "build_flags = -D BUILD_VERSION='\"GUI-Generic {$gui}\"'\n");
            file_put_contents($work . '/builder.json', json_encode(['version' => $builder]));
            file_put_contents($work . '/notatka.txt', $note);
            $git('add', '-A');
            $git('commit', '-q', '-m', $note);

            return $git('rev-parse', 'HEAD');
        };

        try {
            exec('git init -q --bare ' . escapeshellarg($dataDir . '/origin.git'));
            $git('init', '-q', '-b', 'main');
            $git('remote', 'add', 'origin', $dataDir . '/origin.git');
            $first = $commit('26.09.20', '6.1.12', 'start');
            $git('push', '-q', 'origin', 'main', 'main:devloop');

            $sync = new SourcesSync($this->provider(), new ArduinoCli('ggb'), new StateStore($this->createStub(Connection::class), $dataDir), new SourceVersionStore(null, $dataDir), $dataDir, [$first => 'test']);
            $head = static fn(string $name): string => trim((string) shell_exec('git -C ' . escapeshellarg($dataDir . '/github/' . $name) . ' rev-parse HEAD'));
            $sync->sync('test');
            self::assertSame($first, $head('gg'));
            // Wersje zapisane przez synchronizację (bez odwiedzin strony trybu) — bez bazy: pliki w katalogu danych
            $versions = new SourceVersionStore(null, $dataDir);
            self::assertSame('26.09.20', $versions->get('guiVer'));
            self::assertSame('6.1.12', $versions->get('jsonVerTest'));
            self::assertSame(BuilderVersion::current()->version, $versions->get('builderVer'));
            self::assertSame(BuilderVersion::current()->buildVersion, $versions->get('builderBuildVer'));
            self::assertNull($versions->get('builderVerTest'), 'wersja buildera jedna dla wszystkich trybów');

            // Commit bez zmiany wersji: tryb główny zostaje, testowy idzie do HEAD
            $second = $commit('26.09.20', '6.1.12', 'poprawka');
            $git('push', '-q', 'origin', 'main', 'main:devloop');
            $report = $sync->sync('test')->toArray();
            self::assertSame($first, $head('gg'));
            self::assertStringStartsWith('bez zmian (main): wersja 26.09.20, builder.json 6.1.12, na origin 1', $this->message($report, 'gg'));
            self::assertSame($second, $head('gg-test'));

            // Podbicie wersji w builder.json wystarcza
            $third = $commit('26.09.20', '6.1.13', 'nowa opcja');
            $git('push', '-q', 'origin', 'main', 'main:devloop');
            $sync->sync('test');
            self::assertSame($third, $head('gg'));
            self::assertSame('6.1.13', $versions->get('jsonVer'));

            // Podbicie BUILD_VERSION również
            $fourth = $commit('26.09.24', '6.1.13', 'nowa wersja');
            $git('push', '-q', 'origin', 'main', 'main:devloop');
            $sync->sync('test');
            self::assertSame($fourth, $head('gg'));

            // Przejście na builder.yaml z tą samą wersją — tryb główny zostaje (wersja pliku ta sama)
            unlink($work . '/builder.json');
            file_put_contents($work . '/builder.yaml', "version: '6.1.13'\n");
            $git('add', '-A');
            $git('commit', '-q', '-m', 'builder.yaml');
            $git('push', '-q', 'origin', 'main', 'main:devloop');
            $report = $sync->sync('test')->toArray();
            self::assertSame($fourth, $head('gg'));
            self::assertStringStartsWith('bez zmian (main): wersja 26.09.24, builder.yaml 6.1.13', $this->message($report, 'gg'));

            // Podbicie wersji w builder.yaml przełącza źródła
            file_put_contents($work . '/builder.yaml', "version: '26.09.25'\n");
            $git('commit', '-q', '-am', 'wersja YAML');
            $fifth = $git('rev-parse', 'HEAD');
            $git('push', '-q', 'origin', 'main', 'main:devloop');
            $sync->sync('test');
            self::assertSame($fifth, $head('gg'));
            self::assertSame('26.09.25', $versions->get('jsonVer'));
        } finally {
            exec('rm -rf ' . escapeshellarg($dataDir));
        }
    }

    public function testRepozytoriumInnegoProjektuJestOdrzucane(): void
    {
        $dataDir = sys_get_temp_dir() . '/ggb-zrodla-' . uniqid();
        $_SERVER['GITHUB_GG'] = $dataDir . '/projekt.git';
        $_SERVER['GITHUB_GG_BRANCH_TEST'] = '';
        $_SERVER['GITHUB_GG_FORK'] = '';
        $repo = static function (string $name, string $note) use ($dataDir): string {
            $work = $dataDir . '/' . $name;
            $git = 'git -C ' . escapeshellarg($work) . ' -c user.name=t -c user.email=t@t ';
            mkdir($work, 0777, true);
            file_put_contents($work . '/platformio.ini', "build_flags = -D BUILD_VERSION='\"GUI-Generic 26.10.16\"'\n");
            file_put_contents($work . '/notatka.txt', $note);
            exec('git init -q --bare ' . escapeshellarg($dataDir . '/' . $name . '.git'));
            exec($git . 'init -q -b main && ' . $git . 'add -A && ' . $git . 'commit -q -m ' . escapeshellarg($note)
                . ' && ' . $git . 'push -q ' . escapeshellarg($dataDir . '/' . $name . '.git') . ' main 2>&1', $out, $code);
            self::assertSame(0, $code, implode("\n", $out));

            return trim((string) shell_exec($git . 'rev-parse HEAD'));
        };

        try {
            $root = $repo('projekt', 'projekt');
            $repo('obcy', 'obcy projekt');
            $sync = new SourcesSync($this->provider(), new ArduinoCli('ggb'), new StateStore($this->createStub(Connection::class), $dataDir), new SourceVersionStore(null, $dataDir), $dataDir, [$root => 'test']);
            $gg = $dataDir . '/github/gg';

            $sync->sync('test');
            self::assertSame($root . "\n", file_get_contents($gg . '/.git/ggb-zrodla'));
            self::assertTrue(SourceMode::Main->isReady($dataDir, $this->provider()));

            // Zmiana ustawień na inny projekt: źródła i adres bez zmian, tryb niedostępny z powodem
            $_SERVER['GITHUB_GG'] = $dataDir . '/obcy.git';
            $report = $sync->sync('test')->toArray();
            self::assertStringContainsString('nie jest projektem GUI-Generic-NX ani jego forkiem', $this->message($report, 'gg'));
            self::assertFalse($report['ok']);
            self::assertSame($root, trim((string) shell_exec('git -C ' . escapeshellarg($gg) . ' rev-parse HEAD')));
            self::assertSame($dataDir . '/projekt.git', trim((string) shell_exec('git -C ' . escapeshellarg($gg) . ' remote get-url origin')));
            self::assertFileDoesNotExist($gg . '/.git/ggb-zrodla');
            self::assertFalse(SourceMode::Main->isReady($dataDir, $this->provider()));
            self::assertSame(SourceUnavailablePage::REJECTED, SourceMode::Main->unavailableReason($dataDir, $this->provider()));

            // Powrót do właściwego repozytorium przywraca tryb
            $_SERVER['GITHUB_GG'] = $dataDir . '/projekt.git';
            $sync->sync('test');
            self::assertTrue(SourceMode::Main->isReady($dataDir, $this->provider()));

            // Gałąź usunięta z repozytorium (np. po scaleniu) — komunikat o braku gałęzi, nie o obcym projekcie
            $_SERVER['GITHUB_GG_BRANCH'] = 'usunieta';
            $report = $sync->sync('test')->toArray();
            self::assertStringContainsString('nie ma gałęzi usunieta', $this->message($report, 'gg'));
            self::assertSame($root, trim((string) shell_exec('git -C ' . escapeshellarg($gg) . ' rev-parse HEAD')));
            $_SERVER['GITHUB_GG_BRANCH'] = 'main';
            $sync->sync('test');
            self::assertTrue(SourceMode::Main->isReady($dataDir, $this->provider()));
            self::assertFalse(SourceIdentity::isRejected($gg));

            // Pierwsze klonowanie innego projektu nie zostawia katalogu
            exec('rm -rf ' . escapeshellarg($gg));
            $_SERVER['GITHUB_GG'] = $dataDir . '/obcy.git';
            $report = $sync->sync('test')->toArray();
            self::assertStringContainsString('nie jest projektem GUI-Generic-NX', $this->message($report, 'gg'));
            self::assertDirectoryDoesNotExist($gg);
            self::assertSame(SourceUnavailablePage::PREPARING, SourceMode::Main->unavailableReason($dataDir, $this->provider()));
        } finally {
            exec('rm -rf ' . escapeshellarg($dataDir));
        }
    }

    public function testKontrolaWPowloceRozpoznajePochodzenie(): void
    {
        $dataDir = sys_get_temp_dir() . '/ggb-zrodla-' . uniqid();
        mkdir($dataDir);
        $git = 'git -C ' . escapeshellarg($dataDir) . ' -c user.name=t -c user.email=t@t ';
        try {
            exec($git . 'init -q -b main && ' . $git . 'commit -q --allow-empty -m obcy');
            exec('cd ' . escapeshellarg($dataDir) . ' && ' . SourceIdentity::shellCheck('main'), $out, $code);
            self::assertNotSame(0, $code, 'repozytorium bez commitu odniesienia');
        } finally {
            exec('rm -rf ' . escapeshellarg($dataDir));
        }
        self::assertStringContainsString(array_key_first(SourceIdentity::ROOTS), SourceIdentity::shellCheck('origin/main'));
    }

    /**
     * @param array{results: list<array{name: string, ok: bool, message: string}>} $report
     */
    private function message(array $report, string $name): string
    {
        foreach ($report['results'] as $result) {
            if ($result['name'] === $name) {
                return $result['message'];
            }
        }

        return '';
    }

    private function provider(): SettingsProvider
    {
        return new SettingsProvider(null, new SettingsCatalog([new GithubSettings(), new BuilderSettings()]), new SecretCipher(SecretCipher::generateKey()));
    }
}
