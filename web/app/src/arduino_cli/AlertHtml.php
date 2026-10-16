<?php

/**
 * GUI-Generic Builder
 * AlertHtml.php — filtr HTML komunikatów opcji (pola „alertOn” i „alertOff” w builder.yaml)
 *
 * Komunikaty trafiają do okna SweetAlert jako HTML. Zostają tylko znaczniki z listy TAGS, bez atrybutów;
 * wyjątek: „href” w <a> z adresem http(s) — link otwiera się w nowej karcie. Inne znaczniki są usuwane,
 * a ich treść zostaje jako tekst (treść <script> i <style> jest usuwana w całości).
 *
 * @author Goral64
 */

namespace arduino_cli;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

use function htmlspecialchars;
use function in_array;
use function preg_match;
use function strpbrk;
use function trim;

use const ENT_HTML5;
use const ENT_NOQUOTES;
use const ENT_QUOTES;
use const LIBXML_NOERROR;

final class AlertHtml
{
    /** Dozwolone znaczniki */
    public const TAGS = ['a', 'b', 'strong', 'i', 'em', 'u', 'code', 'br', 'p', 'ul', 'ol', 'li'];

    /** Znaczniki usuwane razem z treścią */
    private const DROPPED = ['script', 'style'];

    public static function filter(string $html): string
    {
        // Zwykły tekst bez znaczników i encji zostaje bez zmian
        if (strpbrk($html, '<&') === false) {
            return $html;
        }
        $document = HTMLDocument::createFromString(
            '<!DOCTYPE html><html><body>' . $html,
            LIBXML_NOERROR,
            'UTF-8',
        );
        $body = $document->body;

        return $body === null ? '' : self::children($body);
    }

    private static function children(Node $node): string
    {
        $result = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof Text) {
                $result .= htmlspecialchars($child->data, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
            } elseif ($child instanceof Element) {
                $result .= self::element($child);
            }
        }

        return $result;
    }

    private static function element(Element $element): string
    {
        $tag = $element->localName;
        if (in_array($tag, self::DROPPED, true)) {
            return '';
        }
        if (!in_array($tag, self::TAGS, true)) {
            return self::children($element);
        }
        if ($tag === 'br') {
            return '<br>';
        }
        if ($tag === 'a') {
            $href = trim((string) $element->getAttribute('href'));
            // Link bez adresu http(s) — zostaje sam tekst
            if (preg_match('~^https?://~i', $href) !== 1) {
                return self::children($element);
            }

            return '<a href="' . htmlspecialchars($href, ENT_QUOTES | ENT_HTML5, 'UTF-8')
                . '" target="_blank" rel="noopener noreferrer">' . self::children($element) . '</a>';
        }

        return '<' . $tag . '>' . self::children($element) . '</' . $tag . '>';
    }
}
