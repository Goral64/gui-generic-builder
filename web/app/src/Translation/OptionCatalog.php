<?php

/**
 * GUI-Generic Builder
 * OptionCatalog.php — pliki tłumaczeń opisów opcji: translations/options.<język>.xlf (XLIFF 1.2, domena „options”)
 *
 * <source> = tekst angielski z builder.yaml (klucz tłumaczenia Symfony), <target> = tłumaczenie,
 * notatki: miejsce w builder.yaml (np. SUPLA_HTTP_UPDATE.desc) i tekst polski — kontekst dla tłumacza.
 * Atrybut id to skrót tekstu źródłowego: Symfony go nie używa, XLIFF wymaga unikalnego.
 *
 * @author Goral64
 */

namespace App\Translation;

use DOMDocument;
use DOMElement;

use function file_put_contents;
use function is_file;
use function ksort;
use function sha1;
use function substr;
use function uasort;

final class OptionCatalog
{
    public const DOMAIN = 'options';
    private const NS = 'urn:oasis:names:tc:xliff:document:1.2';

    public function __construct(private readonly string $directory) {}

    public function file(string $language): string
    {
        return $this->directory . '/' . self::DOMAIN . '.' . $language . '.xlf';
    }

    /**
     * @return array<string, array{target: string, place: string, pl: string}> tekst źródłowy → tłumaczenie
     */
    public function load(string $language): array
    {
        $file = $this->file($language);
        if (!is_file($file)) {
            return [];
        }
        $document = new DOMDocument();
        if (!@$document->load($file)) {
            throw new \RuntimeException("Nieprawidłowy plik XLIFF: {$file}");
        }
        $entries = [];
        foreach ($document->getElementsByTagNameNS(self::NS, 'trans-unit') as $unit) {
            $source = self::child($unit, 'source');
            $target = self::child($unit, 'target');
            if ($source === '' || $target === '') {
                continue;
            }
            $entries[$source] = ['target' => $target, 'place' => self::note($unit, 'place'), 'pl' => self::note($unit, 'pl')];
        }

        return $entries;
    }

    /**
     * @param array<string, array{target: string, place: string, pl: string}> $entries
     */
    public function save(string $language, array $entries): void
    {
        ksort($entries);
        uasort($entries, static fn(array $a, array $b): int => $a['place'] <=> $b['place']);

        $document = new DOMDocument('1.0', 'utf-8');
        $document->formatOutput = true;
        $xliff = self::element($document, $document, 'xliff');
        $xliff->setAttribute('version', '1.2');
        $file = self::element($document, $xliff, 'file');
        $file->setAttribute('source-language', 'en');
        $file->setAttribute('target-language', $language);
        $file->setAttribute('datatype', 'plaintext');
        $file->setAttribute('original', 'builder.yaml');
        $body = self::element($document, $file, 'body');
        foreach ($entries as $source => $entry) {
            $unit = self::element($document, $body, 'trans-unit');
            $unit->setAttribute('id', substr(sha1((string) $source), 0, 12));
            self::element($document, $unit, 'source', (string) $source);
            self::element($document, $unit, 'target', $entry['target']);
            foreach (['place' => $entry['place'], 'pl' => $entry['pl']] as $from => $text) {
                if ($text !== '') {
                    self::element($document, $unit, 'note', $text)->setAttribute('from', $from);
                }
            }
        }

        if (file_put_contents($this->file($language), $document->saveXML()) === false) {
            throw new \RuntimeException('Nie można zapisać ' . $this->file($language));
        }
    }

    private static function element(DOMDocument $document, DOMDocument|DOMElement $parent, string $name, ?string $text = null): DOMElement
    {
        $element = $document->createElementNS(self::NS, $name);
        if ($text !== null) {
            $element->appendChild($document->createTextNode($text));
        }
        $parent->appendChild($element);

        return $element;
    }

    private static function child(DOMElement $unit, string $name): string
    {
        $node = $unit->getElementsByTagNameNS(self::NS, $name)->item(0);

        return $node === null ? '' : $node->textContent;
    }

    private static function note(DOMElement $unit, string $from): string
    {
        foreach ($unit->getElementsByTagNameNS(self::NS, 'note') as $note) {
            if ($note->getAttribute('from') === $from) {
                return $note->textContent;
            }
        }

        return '';
    }
}
