<?php

declare(strict_types=1);

namespace Tests\Unit\Translation;

use App\Translation\OptionCatalog;
use App\Translation\OptionTexts;
use arduino_cli\AlertHtml;
use arduino_cli\Translate;
use Config\Languages;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;

/**
 * Tłumaczenia opisów opcji: teksty z builder.yaml (pl + en), pliki translations/options.<język>.xlf, wybór tekstu.
 */
final class OptionTranslationsTest extends TestCase
{
    private const TRANSLATIONS = __DIR__ . '/../../../translations';

    private const CONFIG = [
        'version' => '26.10.23',
        'BOARDS' => ['esp32' => []],
        'BASIC' => [
            'SUPLA_HTTP_UPDATE' => [
                'name' => 'Aktualizacja przez HTTP',
                'desc' => 'Opis polski',
                'alertOff' => 'Wyłączenie',
                'en' => ['name' => 'HTTP update', 'desc' => 'English description', 'alertOff' => 'Disabling'],
                'de' => ['name' => 'HTTP-Update', 'desc' => 'Deutsche Beschreibung'],
            ],
            'SUPLA_ONLY_PL' => ['name' => 'Tylko po polsku'],
        ],
        'SECTIONS' => ['BASIC' => ['pl' => 'Podstawowe', 'en' => 'Basic', 'de' => 'Grundlegend']],
    ];

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-options-' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testSourceTextsAreEnglishOrPolish(): void
    {
        $texts = OptionTexts::fromConfig(self::CONFIG);
        $bySource = array_column($texts, 'place', 'source');

        self::assertSame('SUPLA_HTTP_UPDATE.name', $bySource['HTTP update']);
        self::assertSame('SUPLA_HTTP_UPDATE.alertOff', $bySource['Disabling']);
        self::assertSame('SUPLA_ONLY_PL.name', $bySource['Tylko po polsku'], 'bez en — tekst polski');
        self::assertSame('section.BASIC', $bySource['Basic']);
        self::assertCount(5, $texts);
    }

    public function testLegacyTranslations(): void
    {
        self::assertSame(
            ['HTTP update' => 'HTTP-Update', 'English description' => 'Deutsche Beschreibung', 'Basic' => 'Grundlegend'],
            OptionTexts::legacyTranslations(self::CONFIG, 'de'),
        );
        self::assertSame([], OptionTexts::legacyTranslations(self::CONFIG, 'it'));
    }

    public function testCatalogRoundTripAndSymfonyLoader(): void
    {
        $catalog = new OptionCatalog($this->dir);
        $entries = [
            'HTTP update' => ['target' => 'HTTP-Update', 'place' => 'SUPLA_HTTP_UPDATE.name', 'pl' => 'Aktualizacja przez HTTP'],
            '<b>Defaults:</b> 5 V & {x}' => ['target' => '<b>Standard:</b> 5 V & {x}', 'place' => 'SUPLA_X.alertOn', 'pl' => ''],
        ];
        $catalog->save('de', $entries);

        self::assertEquals($entries, $catalog->load('de'));
        self::assertSame([], $catalog->load('it'), 'brak pliku');

        $translator = $this->translator(['de' => $catalog->file('de')]);
        Translate::setTranslator($translator);
        self::assertSame('HTTP-Update', Translate::option('HTTP update', 'de'));
        self::assertSame('<b>Standard:</b> 5 V & {x}', Translate::option('<b>Defaults:</b> 5 V & {x}', 'de'), 'bez ICU i parametrów');
        self::assertSame('Changed English text', Translate::option('Changed English text', 'de'), 'brak tłumaczenia — angielski');
        self::assertSame('HTTP update', Translate::option('HTTP update', 'it'));
    }

    public function testRepositoryCatalogsForAllExtraLanguages(): void
    {
        $catalog = new OptionCatalog(self::TRANSLATIONS);
        $files = [];
        foreach (array_diff(Languages::SUPPORTED_LANGUAGES, ['pl', 'en']) as $language) {
            $file = $catalog->file($language);
            self::assertFileExists($file, "Brak tłumaczeń opisów opcji: {$language}");
            $files[$language] = $file;
            foreach ($catalog->load($language) as $source => $entry) {
                self::assertNotSame('', $entry['place'], "Brak miejsca w builder.yaml ({$language}): {$source}");
                // Komunikaty alertOn/alertOff idą do okna jako HTML — tłumaczenie musi przejść filtr bez zmian,
                // jeśli przechodzi go tekst źródłowy
                if (AlertHtml::filter($source) === $source) {
                    self::assertSame($entry['target'], AlertHtml::filter($entry['target']), "Niedozwolony HTML ({$language}): {$entry['place']}");
                }
            }
        }
        $translator = $this->translator($files);
        foreach (array_keys($files) as $language) {
            self::assertNotEmpty($translator->getCatalogue($language)->all(OptionCatalog::DOMAIN), "Symfony nie wczytał: {$language}");
        }
    }

    /**
     * @param array<string, string> $files język → plik XLIFF
     */
    private function translator(array $files): Translator
    {
        $translator = new Translator('pl');
        $translator->addLoader('xlf', new XliffFileLoader());
        foreach ($files as $language => $file) {
            $translator->addResource('xlf', $file, $language, OptionCatalog::DOMAIN);
        }
        $translator->setFallbackLocales(['en']);

        return $translator;
    }
}
