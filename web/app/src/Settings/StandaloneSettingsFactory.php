<?php

/**
 * GUI-Generic Builder
 * StandaloneSettingsFactory.php — dostawca ustawień bez kontenera usług
 *
 * Używany przed zbudowaniem kontenera (App\Kernel::boot()) i w analizie statycznej.
 * Sekcje katalogu wczytywane są z katalogu Section — wszystkie sekcje muszą się tam znajdować.
 *
 * @author Goral64
 */

namespace App\Settings;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

use function basename;
use function getenv;
use function glob;
use function is_string;

final class StandaloneSettingsFactory
{
    private static ?\Doctrine\DBAL\Connection $connection = null;

    private static bool $connectionCreated = false;

    /**
     * @param bool $withDatabase false = tylko zmienne środowiskowe i wartości domyślne
     */
    public static function create(bool $withDatabase = true): SettingsProvider
    {
        return new SettingsProvider(
            $withDatabase ? self::connection() : null,
            new SettingsCatalog(self::sections()),
            new SecretCipher(self::env('SETTINGS_ENCRYPTION_KEY')),
        );
    }

    /**
     * @return list<SettingsSectionInterface>
     */
    private static function sections(): array
    {
        $sections = [];
        foreach (glob(__DIR__ . '/Section/*.php') ?: [] as $file) {
            $class = __NAMESPACE__ . '\\Section\\' . basename($file, '.php');
            $section = new $class();
            if ($section instanceof SettingsSectionInterface) {
                $sections[] = $section;
            }
        }

        return $sections;
    }

    /**
     * Połączenie z bazą bez kontenera — wspólne dla ustawień i stanu aplikacji (App\State\StateStore).
     */
    public static function connection(): ?\Doctrine\DBAL\Connection
    {
        if (self::$connectionCreated) {
            return self::$connection;
        }
        self::$connectionCreated = true;
        $url = self::env('DATABASE_URL');
        if ($url === null || $url === '') {
            return null;
        }
        $params = (new DsnParser(['mysql' => 'pdo_mysql']))->parse($url);

        // Połączenie leniwe — nawiązywane przy pierwszym zapytaniu
        return self::$connection = DriverManager::getConnection($params);
    }

    private static function env(string $name): ?string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        return is_string($value) ? $value : null;
    }
}
