<?php
/**
 * GUI-Generic Builder
 * Version.php
 * @author Goral64
 * @create 23.02.2025 21:11
 */

namespace Config;

use App\Builder\BuilderVersion;
use App\Sources\BuilderFile;
use App\Sources\SourceIdentity;
use App\Sources\SourceMode;
use App\State\SourceVersionStore;
use App\Sources\SuplaDeviceVersion;

use function chmod;
use function define;
use function escapeshellarg;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function preg_match;
use function is_array;
use function is_scalar;
use function preg_replace;
use function stream_context_create;

use const BASH_EXT;
use const BUILDER_JSON;
use const DATA_DIR;
use const GITHUB_TOKEN;
use const JSON_VER;
use const PLATFORMIO;

/**
 * Version
 */
final class Version
{
    /** Wersja używana tylko wtedy, gdy nie udało się pobrać platformio.ini i nie ma jeszcze zapisanej wersji */
    private const FALLBACK_GUI_VERSION = '26.03.10';

    /** Limit czasu pobrania pliku z GitHuba [s] — bez niego przy problemach z siecią każde żądanie strony czekało
     * do 60 s (default_socket_timeout) na każdy plik */
    private const FETCH_TIMEOUT = 5;

    public static function init(): void
    {
        // Wersja buildera i wersja kompilacji (segment bv) z config/builder_version.yaml
        $builder = BuilderVersion::current();
        $store = SourceVersionStore::shared();
        // Tryb bez źródeł (brak ustawień albo repozytorium jeszcze niesklonowane): bez pobierania z GitHuba i bez
        // zlecania aktualizacji — tylko zapisane wersje, żeby działały pobrania gotowych firmware i panel
        if(!SourceMode::current()->isReady(DATA_DIR)) {
            define('GUI_VERSION', $store->get(GUI_VER) ?? self::FALLBACK_GUI_VERSION);
            define('BUILDER_VERSION', $builder->version);
            define('BUILDER_PATH_VERSION', self::builderPathVersion($builder->buildVersion, $store->get(JSON_VER)));
            define('GUI_GENERIC_LIB', []);
            define('SUPLADEVICE_VERSION', '');

            return;
        }
        // Token repozytorium bieżącego trybu (fork ma własny)
        $context = stream_context_create(self::httpOptions(GITHUB_TOKEN ?: null));
        $platformio = @file_get_contents(PLATFORMIO, false, $context);
        // Plik opisu opcji: builder.yaml albo builder.json — według lokalnych źródeł trybu
        $builderName = BuilderFile::nameIn(GUI_SOURCE_DIR);
        $builderjson = @file_get_contents(self::builderUrl($builderName), false, $context);
        if($builderjson === false && $builderName === BuilderFile::JSON) {
            // Repozytorium mogło właśnie przejść na YAML (builder.json usunięty) — bez tego wersja pliku nie zmieniłaby
            // się i źródła nie przełączyłyby się na nowy plik
            $builderName = BuilderFile::YAML;
            $builderjson = @file_get_contents(self::builderUrl($builderName), false, $context);
        }
        // Gdy plików nie da się pobrać (chwilowy problem z siecią albo GitHubem), wersji nie zgadujemy: bierze się
        // ją z lokalnych źródeł trybu (to z nich kompiluje się firmware). Inaczej fałszywa różnica wersji zlecałaby
        // niepotrzebną aktualizację źródeł.
        if($platformio === false) {
            $platformio = @file_get_contents(GUI_SOURCE_DIR . '/platformio.ini');
        }
        if($builderjson === false) {
            $builderName = BuilderFile::nameIn(GUI_SOURCE_DIR);
            $builderjson = @file_get_contents(GUI_SOURCE_DIR . '/' . $builderName);
        }
        $config = BuilderFile::parse((string) $builderjson, $builderName);
        // G — wersja firmware (BUILD_VERSION, segment gv), J — wersja pliku builder.json (razem z B segment bv)
        $guiVer = self::guiVersionFrom((string) $platformio) ?? $store->get(GUI_VER) ?? self::FALLBACK_GUI_VERSION;
        $jsonVer = self::jsonVersionFrom($config) ?? $store->get(JSON_VER) ?? '';
        $ggLib = is_array($config) && isset($config['compiler']['gglib']) ? $config['compiler']['gglib'] : [];
        // -------------------------------------------------------------------------
        define('GUI_VERSION', $guiVer);
        define('BUILDER_VERSION', $builder->version);
        define('BUILDER_PATH_VERSION', self::builderPathVersion($builder->buildVersion, $jsonVer));
        // -------------------------------------------------------------------------
        define('GUI_GENERIC_LIB', $ggLib);
        // Wersja z lokalnych źródeł bieżącego trybu (główny, /test, fork) — ta sama, która trafia do kompilacji
        define('SUPLADEVICE_VERSION', SuplaDeviceVersion::fromSourceDir(GUI_SOURCE_DIR) ?? '');
        // -------------------------------------------------------------------------
        // Zapisane wersje (tabela source_versions, klucze guiVer… i jsonVer…). Brak zapisanej (świeża instalacja,
        // pierwsze uruchomienie po rozdzieleniu wersji) nie jest różnicą. Przejściowy zapis „G-J” z wcześniejszej
        // wersji buildera liczy się jak G.
        $storedGui = $store->get(GUI_VER) ?? $guiVer;
        $storedGui = $storedGui === $guiVer . '-' . $jsonVer ? $guiVer : $storedGui;
        $storedJson = $store->get(JSON_VER) ?? $jsonVer;
        $changed = $storedGui !== $guiVer || $storedJson !== $jsonVer;
        $test = TEST ? ' (test)' : '';
        if($changed) {
            $gitDir = GUI_SOURCE_DIR;
            $branch = escapeshellarg(BRANCH);
            $remoteBranch = escapeshellarg('origin/' . BRANCH);
            // Skrypt wykonuje automation (gui-generic-builder.sh). Przy niepowodzeniu poprzednią wersję w bazie
            // przywraca app:gui:update-recorded (kod wyjścia ≠ 0), dzięki czemu aktualizacja zostanie ponowiona
            // przy kolejnym sprawdzeniu.
            $gitPull = "#!/bin/bash
echo \"GUI$test: " . $guiVer . ' => ' . $storedGui . "\"
echo \"JSON$test: " . ($jsonVer !== '' ? $jsonVer : '-') . ' => ' . ($storedJson !== '' ? $storedJson : '-') . "\"
echo \"cd $gitDir\"
cd {$gitDir} && git fetch origin || { echo \"Aktualizacja kodu GUI-Generic nie powiodła się, przywracam poprzednią wersję...\"; exit 1; }
" . SourceIdentity::shellCheck('origin/' . BRANCH) . " || { echo \"Gałąź {$branch} nie pochodzi od " . SourceIdentity::PROJECT . " — źródła bez zmian\"; exit 1; }
if git checkout -f -B {$branch} {$remoteBranch}; then
    echo \"Kod GUI-Generic zaktualizowany: \$(git log -1 --format='%h %s')\"
else
    echo \"Aktualizacja kodu GUI-Generic nie powiodła się, przywracam poprzednią wersję...\"
    exit 1
fi
";
            if(!file_exists(DATA_DIR . '/' . GUI_VER . BASH_EXT)) {
                file_put_contents(DATA_DIR . '/' . GUI_VER . BASH_EXT, $gitPull);
                chmod(DATA_DIR . '/' . GUI_VER . BASH_EXT, 0750);
            }
        }
        $store->set(GUI_VER, $guiVer);
        $store->set(JSON_VER, $jsonVer);
        // Wersja buildera tylko do podglądu w panelu
        $store->set(SourceVersionStore::BUILDER, $builder->version);
        $store->set(SourceVersionStore::BUILDER_BUILD, $builder->buildVersion);
    }

    /**
     * Opcje strumienia do pobierania plików z GitHuba: zawsze limit czasu, nagłówek z tokenem tylko przy tokenie.
     *
     * @return array{http: array{timeout: int, header?: string}}
     */
    public static function httpOptions(?string $token): array
    {
        $http = ['timeout' => self::FETCH_TIMEOUT];
        if($token) {
            $http['header'] = "Authorization: token {$token}\r\nUser-Agent: PHP\r\n";
        }

        return ['http' => $http];
    }

    /**
     * G: BUILD_VERSION z platformio.ini („GUI-Generic 26.09.23” albo samo „26.09.23”), null — brak wpisu.
     */
    public static function guiVersionFrom(string $platformio): ?string
    {
        return preg_match("/BUILD_VERSION='\"(?:GUI-Generic )?([^\"]+)\"'/", $platformio, $m) === 1 ? $m[1] : null;
    }

    /**
     * J: pole version z pliku opisu opcji (builder.yaml / builder.json — wersja pliku), null — brak pliku lub pola.
     *
     * @param array<mixed>|null $config zawartość pliku (BuilderFile::parse)
     */
    public static function jsonVersionFrom(?array $config): ?string
    {
        return is_array($config) && is_scalar($config['version'] ?? null) ? (string) $config['version'] : null;
    }

    /**
     * Adres pliku opisu opcji na GitHubie (BUILDER_JSON wskazuje builder.json w gałęzi trybu).
     */
    private static function builderUrl(string $name): string
    {
        return (string) preg_replace('#/builder\.json$#', '/' . $name, BUILDER_JSON);
    }

    /**
     * Segment bv ścieżki firmware „B-J”, np. 6.1.11-6.1.0: wersja buildera i wersja builder.json, bo obie sterują
     * kompilacją. J bez znaków, które psułyby ścieżkę lub nazwę pliku zadania (/, _ …); bez J — samo B.
     */
    public static function builderPathVersion(string $builderVer, ?string $jsonVer): string
    {
        $jsonVer = (string) preg_replace('/[^0-9A-Za-z.+]/', '', (string) $jsonVer);

        return $jsonVer === '' ? $builderVer : $builderVer . '-' . $jsonVer;
    }
}
