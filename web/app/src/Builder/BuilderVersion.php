<?php

/**
 * GUI-Generic Builder
 * BuilderVersion.php — wersja buildera i wersja kompilacji z pliku config/builder_version.yaml
 *
 * Ten sam plik Symfony czyta jako parametry (%builder.version% …); stary kod (Config\Version) korzysta z tej klasy.
 *
 * @author Goral64
 */

namespace App\Builder;

use Symfony\Component\Yaml\Yaml;

use function dirname;
use function is_array;
use function is_scalar;

final class BuilderVersion
{
    public const FILE = 'config/builder_version.yaml';

    private static ?self $current = null;

    private function __construct(
        public readonly string $version,
        public readonly string $buildVersion,
        public readonly string $buildFingerprint,
    ) {}

    /**
     * Wersje z pliku aplikacji (odczyt raz na proces).
     */
    public static function current(): self
    {
        return self::$current ??= self::fromFile(dirname(__DIR__, 2) . '/' . self::FILE);
    }

    public static function fromFile(string $path): self
    {
        $data = Yaml::parseFile($path);
        $parameters = is_array($data) && is_array($data['parameters'] ?? null) ? $data['parameters'] : [];
        $get = static function (string $key) use ($parameters, $path): string {
            $value = $parameters[$key] ?? null;
            if (!is_scalar($value) || (string) $value === '') {
                throw new \RuntimeException("Brak {$key} w {$path}");
            }

            return (string) $value;
        };

        return new self($get('builder.version'), $get('builder.build_version'), $get('builder.build_fingerprint'));
    }
}
