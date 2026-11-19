<?php

/**
 * GUI-Generic Builder
 * OptionTexts.php — teksty opisu opcji z builder.yaml do tłumaczenia przez builder
 *
 * builder.yaml ma tylko polski (pola główne) i angielski (en). Pozostałe języki są w plikach buildera
 * (translations/options.<język>.xlf, OptionCatalog), a kluczem tłumaczenia jest angielski tekst. Zmiana tekstu
 * angielskiego w builder.yaml daje nowy klucz — do czasu nowego tłumaczenia strona pokazuje angielski.
 *
 * @author Goral64
 */

namespace App\Translation;

use arduino_cli\BoardDeclarations;
use arduino_cli\GpioRules;
use arduino_cli\PartitionDeclarations;

use function in_array;
use function is_array;
use function is_string;

final class OptionTexts
{
    /** Tłumaczone pola opcji */
    public const FIELDS = ['name', 'desc', 'alertOn', 'alertOff'];

    /** Sekcje builder.yaml, które nie są grupami opcji formularza */
    private const NOT_OPTIONS = ['version', 'opts', 'Opis struktury', 'SECTIONS', BoardDeclarations::SECTION, PartitionDeclarations::SECTION, GpioRules::SECTION];

    /**
     * Tekst źródłowy (angielski, a bez niego polski) pola opcji — klucz tłumaczenia.
     *
     * @param array<mixed> $data opis opcji z builder.yaml
     */
    public static function source(array $data, string $field): ?string
    {
        foreach ([$data['en'] ?? null, $data] as $texts) {
            if (is_array($texts) && is_string($texts[$field] ?? null) && $texts[$field] !== '') {
                return $texts[$field];
            }
        }

        return null;
    }

    /**
     * Teksty do tłumaczenia: opcje (FIELDS) i nazwy sekcji.
     *
     * @param array<mixed> $config zawartość builder.yaml
     * @return list<array{place: string, source: string, pl: string}>
     */
    public static function fromConfig(array $config): array
    {
        $texts = [];
        foreach (self::options($config) as $option => $data) {
            foreach (self::FIELDS as $field) {
                $source = self::source($data, $field);
                if ($source !== null) {
                    $texts[] = ['place' => $option . '.' . $field, 'source' => $source, 'pl' => is_string($data[$field] ?? null) ? $data[$field] : ''];
                }
            }
        }
        foreach (self::sections($config) as $section => $names) {
            $source = is_string($names['en'] ?? null) && $names['en'] !== '' ? $names['en'] : (is_string($names['pl'] ?? null) ? $names['pl'] : '');
            if ($source !== '') {
                $texts[] = ['place' => 'section.' . $section, 'source' => $source, 'pl' => is_string($names['pl'] ?? null) ? $names['pl'] : ''];
            }
        }

        return $texts;
    }

    /**
     * Dawne tłumaczenia z builder.yaml (pola <język> opcji i sekcji) — do jednorazowego przeniesienia do buildera.
     *
     * @param array<mixed> $config zawartość builder.yaml
     * @return array<string, string> tekst źródłowy → tłumaczenie
     */
    public static function legacyTranslations(array $config, string $language): array
    {
        $translations = [];
        foreach (self::options($config) as $data) {
            $texts = $data[$language] ?? null;
            if (!is_array($texts)) {
                continue;
            }
            foreach (self::FIELDS as $field) {
                $source = self::source($data, $field);
                if ($source !== null && is_string($texts[$field] ?? null) && $texts[$field] !== '') {
                    $translations[$source] = $texts[$field];
                }
            }
        }
        foreach (self::sections($config) as $names) {
            $source = is_string($names['en'] ?? null) && $names['en'] !== '' ? $names['en'] : null;
            if ($source !== null && is_string($names[$language] ?? null) && $names[$language] !== '') {
                $translations[$source] = $names[$language];
            }
        }

        return $translations;
    }

    /**
     * @param array<mixed> $config
     * @return array<string, array<mixed>>
     */
    private static function options(array $config): array
    {
        $options = [];
        foreach ($config as $box => $content) {
            if (!is_string($box) || !is_array($content) || in_array($box, self::NOT_OPTIONS, true)) {
                continue;
            }
            foreach ($content as $option => $data) {
                if (is_string($option) && $option !== 'opts' && is_array($data)) {
                    $options[$option] = $data;
                }
            }
        }

        return $options;
    }

    /**
     * @param array<mixed> $config
     * @return array<string, array<mixed>>
     */
    private static function sections(array $config): array
    {
        $sections = [];
        foreach (is_array($config['SECTIONS'] ?? null) ? $config['SECTIONS'] : [] as $section => $names) {
            if (is_string($section) && is_array($names)) {
                $sections[$section] = $names;
            }
        }

        return $sections;
    }
}
