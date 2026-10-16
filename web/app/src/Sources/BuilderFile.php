<?php

/**
 * GUI-Generic Builder
 * BuilderFile.php — plik opisu opcji firmware w źródłach trybu: builder.yaml (YAML) albo builder.json (JSON)
 *
 * SuplaDeviceGUI przechodzi na YAML (komentarze, walidacja schematem w IDE i CI); GUI-Generic zostaje przy JSON.
 * Oba formaty dają tę samą tablicę — z zachowaną kolejnością sekcji i opcji, więc formularz wygląda tak samo.
 *
 * @author Goral64
 */

namespace App\Sources;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

use function error_log;
use function file_get_contents;
use function is_array;
use function is_file;
use function json_decode;
use function json_last_error_msg;
use function preg_replace;
use function str_ends_with;
use function str_replace;

final class BuilderFile
{
    public const YAML = 'builder.yaml';
    public const JSON = 'builder.json';

    /** Schemat formatu (config/builder.schema.json w builderze, kopia obok builder.yaml w repozytorium firmware) */
    public const SCHEMA = 'builder.schema.json';

    /** Sekcja z opisem formatu w dawnym builder.json — builder ją pomija */
    public const LEGACY_DESCRIPTION = 'Opis struktury';

    /**
     * Nazwa pliku w katalogu źródeł: builder.yaml, gdy istnieje, inaczej builder.json.
     */
    public static function nameIn(string $dir): string
    {
        return is_file($dir . '/' . self::YAML) ? self::YAML : self::JSON;
    }

    /**
     * Zawartość pliku jako tablica; błąd składni — null (z wpisem w logu, żeby było wiadomo, który plik).
     *
     * @return array<mixed>|null
     */
    public static function parse(string $content, string $name): ?array
    {
        if ($content === '') {
            return null;
        }
        if (str_ends_with($name, '.yml') || str_ends_with($name, '.yaml')) {
            try {
                $config = Yaml::parse($content);
            } catch (ParseException $e) {
                error_log("{$name}: błąd składni YAML — {$e->getMessage()}");

                return null;
            }
        } else {
            $config = json_decode($content, true);
            if ($config === null) {
                error_log("{$name}: błąd składni JSON — " . json_last_error_msg());
            }
        }

        return is_array($config) ? $config : null;
    }

    /**
     * Treść builder.yaml z tablicy (np. z builder.json): pierwsza linia wskazuje schemat dla edytorów, sekcja
     * „Opis struktury” odpada (zastępują ją opisy w schemacie i komentarze). Kolejność sekcji i opcji zachowana.
     *
     * @param array<mixed> $config
     */
    public static function toYaml(array $config): string
    {
        unset($config[self::LEGACY_DESCRIPTION]);

        // Pusta tablica jako {} (w builder.json puste wpisy to mapy, np. „esp8266”: {} w BOARDS)
        $yaml = Yaml::dump($config, 6, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
        // Wersja zawsze w cudzysłowie — „26.09” bez niego YAML wczytałby jako liczbę
        $yaml = (string) preg_replace("/^version: '?([^'\n]*)'?$/m", "version: '\$1'", $yaml, 1);
        $yaml = str_replace(': {  }', ': {}', $yaml);

        return "# yaml-language-server: \$schema=./" . self::SCHEMA . "\n"
            . "# Opis opcji firmware dla GUI-Generic Builder. Każda zmiana pliku = podbicie pola version.\n"
            . $yaml;
    }

    /**
     * Plik opisu opcji z katalogu źródeł trybu; brak pliku lub błąd składni — null.
     *
     * @return array<mixed>|null
     */
    public static function fromDir(string $dir): ?array
    {
        $name = self::nameIn($dir);
        $content = @file_get_contents($dir . '/' . $name);

        return $content === false ? null : self::parse($content, $dir . '/' . $name);
    }
}
