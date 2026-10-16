<?php

/**
 * GUI-Generic Builder
 * CoreInstaller.php — instalacja wersji rdzeni Arduino wybranych w panelu (arduino-cli, ESP8266, ESP32)
 *
 * Wybór jest w ustawieniach arduino.*_version (puste = bez zmian), zainstalowane wersje — w katalogu rdzeni
 * (app_state arduino.cores). Rdzenie leżą na wolumenie arduino_data, więc przetrwają odtworzenie kontenera;
 * program arduino-cli jest w obrazie, a wybraną wersję scheduler instaluje ponownie po odtworzeniu kontenera.
 *
 * @author Goral64
 */

namespace App\Arduino;

use App\Settings\SettingsProvider;
use App\State\StateStore;
use DateTimeImmutable;

use function escapeshellarg;
use function is_array;
use function is_string;
use function preg_match;
use function strtotime;
use function time;

final class CoreInstaller
{
    /** Stan ostatniej instalacji dla panelu */
    public const STATE = 'arduino.install';

    /** Pobranie rdzenia ESP32 z narzędziami trwa kilka minut */
    private const INSTALL_TIMEOUT = 1800;

    /** Ponowienie tego samego wyboru po nieudanej instalacji [s] */
    private const RETRY_AFTER = 1800;

    /**
     * Składnik => [ustawienie, klucz w katalogu rdzeni, nazwa w panelu, identyfikator rdzenia]
     * Identyfikator z katalogu bywa pusty (rdzeń niezainstalowany po nieudanej instalacji) — wtedy obowiązuje ten stąd.
     */
    public const COMPONENTS = [
        'cli' => ['setting' => 'arduino.cli_version', 'catalog' => 'arduino', 'label' => 'arduino-cli', 'id' => 'arduino-cli'],
        'esp8266' => ['setting' => 'arduino.esp8266_version', 'catalog' => 'esp8266', 'label' => 'ESP8266', 'id' => 'esp8266:esp8266'],
        'esp32' => ['setting' => 'arduino.esp32_version', 'catalog' => 'esp32', 'label' => 'ESP32', 'id' => 'esp32:esp32'],
    ];

    public function __construct(
        private readonly SettingsProvider $settings,
        private readonly StateStore $state,
        private readonly ArduinoCli $cli,
    ) {}

    /**
     * Wersje w katalogu rdzeni (zainstalowana, najnowsza, do wyboru) dla każdego składnika.
     *
     * @return array<string, array{label: string, id: string, installed: string, latest: string, available: list<string>, base: string, desired: string}>
     */
    public function overview(): array
    {
        $cores = $this->state->get(StateStore::ARDUINO_CORES) ?? [];
        $overview = [];
        foreach (self::COMPONENTS as $component => $meta) {
            $core = is_array($cores[$meta['catalog']] ?? null) ? $cores[$meta['catalog']] : [];
            $installed = is_string($core['installed'] ?? null) ? $core['installed'] : '';
            $available = [];
            foreach (is_array($core['available'] ?? null) ? $core['available'] : [$installed] as $version) {
                if (is_string($version) && $version !== '') {
                    $available[] = $version;
                }
            }
            $overview[$component] = [
                'label' => $meta['label'],
                'id' => is_string($core['id'] ?? null) && $core['id'] !== '' ? $core['id'] : $meta['id'],
                'installed' => $installed,
                'latest' => is_string($core['latest'] ?? null) ? $core['latest'] : $installed,
                'available' => $available,
                'base' => is_string($core['base'] ?? null) ? $core['base'] : '',
                'desired' => $this->settings->get($meta['setting']),
            ];
        }

        return $overview;
    }

    /**
     * Składniki, których wybrana wersja różni się od zainstalowanej.
     *
     * @return array<string, array{label: string, id: string, installed: string, desired: string}>
     */
    public function pending(): array
    {
        $pending = [];
        foreach ($this->overview() as $component => $core) {
            if ($core['desired'] !== '' && $core['desired'] !== $core['installed']) {
                $pending[$component] = [
                    'label' => $core['label'],
                    'id' => $core['id'],
                    'installed' => $core['installed'],
                    'desired' => $core['desired'],
                ];
            }
        }

        return $pending;
    }

    /**
     * Instaluje wersję składnika w kontenerze arduino_cli i sprawdza wynik — arduino-cli potrafi zakończyć się
     * kodem sukcesu mimo nieudanej instalacji platformy (przerwane pobieranie). Wyjątek przy błędzie.
     */
    public function install(string $component, string $id, string $version): void
    {
        if (preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
            throw new \InvalidArgumentException("Nieprawidłowa wersja: {$version}");
        }
        if ($component === 'cli') {
            // Oficjalny instalator w miejsce programu z obrazu; po odtworzeniu kontenera scheduler zainstaluje go ponownie
            // (wybór jest w ustawieniach, a instalacja trwa chwilę — w odróżnieniu od rdzeni, które leżą na wolumenie)
            $this->cli->shell(
                'curl -fsSL https://raw.githubusercontent.com/arduino/arduino-cli/master/install.sh'
                . ' | BINDIR=/usr/local/bin sh -s ' . escapeshellarg($version),
                self::INSTALL_TIMEOUT,
            );
            $this->verify($component, $id, $version);

            return;
        }
        if (preg_match('/^[a-z0-9]+:[a-z0-9]+$/', $id) !== 1) {
            throw new \InvalidArgumentException("Nieprawidłowy identyfikator rdzenia: {$id}");
        }
        $install = 'arduino-cli core update-index && arduino-cli core install ' . escapeshellarg($id . '@' . $version);
        $error = null;
        try {
            $this->cli->shell($install, self::INSTALL_TIMEOUT);
        } catch (\RuntimeException $e) {
            $error = $e;
        }
        if ($this->installedVersion($component, $id) === $version) {
            return;
        }
        // Aktualizacja rdzenia zainstalowanego w obrazie potrafi się nie udać („is not managed by platform index”)
        // i zostawić katalog bez rdzenia — wtedy instalacja od zera przechodzi bez problemu
        $this->cli->shell(
            'arduino-cli core uninstall ' . escapeshellarg($id) . ' || true; ' . $install,
            self::INSTALL_TIMEOUT,
        );
        $this->verify($component, $id, $version, $error);
    }

    /**
     * Wersja faktycznie zainstalowana w kontenerze (z arduino-cli, nie z katalogu rdzeni).
     */
    public function installedVersion(string $component, string $id): string
    {
        if ($component === 'cli') {
            $version = $this->cli->json(['version'])['VersionString'] ?? '';

            return is_string($version) ? $version : '';
        }
        $platforms = $this->cli->json(['core', 'list'])['platforms'] ?? [];
        foreach (is_array($platforms) ? $platforms : [] as $platform) {
            if (is_array($platform) && ($platform['id'] ?? null) === $id && is_string($platform['installed_version'] ?? null)) {
                return $platform['installed_version'];
            }
        }

        return '';
    }

    private function verify(string $component, string $id, string $version, ?\RuntimeException $earlier = null): void
    {
        $installed = $this->installedVersion($component, $id);
        if ($installed !== $version) {
            throw new \RuntimeException(
                'instalacja nie powiodła się — po niej zainstalowana wersja to ' . ($installed !== '' ? $installed : 'brak')
                . ", oczekiwano {$version}" . ($earlier !== null ? ' (pierwsza próba: ' . $earlier->getMessage() . ')' : ''),
            );
        }
    }

    /**
     * Stan instalacji dla panelu i dla harmonogramu (bez automatycznego ponawiania po błędzie).
     *
     * @param array<string, string> $desired składnik => wersja, której dotyczy wynik
     */
    public function recordState(string $status, string $message, array $desired): void
    {
        $this->state->put(self::STATE, [
            'status' => $status,
            'message' => $message,
            'desired' => $desired,
            'at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return array{status: string, message: string, desired: array<string, string>, at: string}|null
     */
    public function lastState(): ?array
    {
        $state = $this->state->fromDatabase(self::STATE);
        if ($state === null || !is_string($state['status'] ?? null)) {
            return null;
        }
        /** @var array{status: string, message: string, desired: array<string, string>, at: string} $state */

        return $state;
    }

    /**
     * Czy harmonogram może sam uruchomić instalację: są różnice i nie jest to ten sam wybór, który przed chwilą się
     * nie udał. Ten sam wybór ponawiany jest najwyżej co RETRY_AFTER (nieudana instalacja może zostawić rdzeń
     * nieużywalny), a od razu — po zapisaniu wyboru w panelu (zlecenie zadania).
     */
    public function shouldAutoInstall(): bool
    {
        $pending = $this->pending();
        if ($pending === []) {
            return false;
        }
        $last = $this->lastState();
        if ($last === null || $last['status'] !== 'error') {
            return true;
        }
        $desired = [];
        foreach ($pending as $component => $core) {
            $desired[$component] = $core['desired'];
        }
        if ($desired != $last['desired']) {
            return true;
        }
        $failedAt = strtotime($last['at']);

        return $failedAt !== false && $failedAt < time() - self::RETRY_AFTER;
    }
}
