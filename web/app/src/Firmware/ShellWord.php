<?php

/**
 * GUI-Generic Builder
 * ShellWord.php — tekst zamówienia (nazwa płytki, definicja JSON) jako słowo skryptu kompilacji
 *
 * Nazwy szablonów mają nawiasy („Sonoff TX T3 (3 channels)”), a definicję JSON wpisuje użytkownik. Bez cudzysłowów
 * bash kończył skrypt błędem składni zaraz po kompilacji, a znaki $( ) w definicji wykonywały się w kontenerze.
 * Tekst bez znaków specjalnych powłoki zostaje bez zmian — ten sam skrypt co dotąd i ta sama nazwa pobieranego pliku.
 *
 * @author Goral64
 */

declare(strict_types=1);

namespace App\Firmware;

use function escapeshellarg;
use function in_array;
use function preg_match;
use function strtr;

final class ShellWord
{
    /** Znaki, przy których tekst trzeba wziąć w cudzysłów (spacje rozdzielają tylko słowa echo — bez znaczenia) */
    private const SPECIAL = '/[\'"\\\\`$!(){}\[\]<>|&;*?~#\r\n]/';

    /** Puste wartości zamówienia — echo wypisuje je tak samo jak dotąd */
    private const EMPTY = ['', '""'];

    public static function quote(string $text): string
    {
        if (in_array($text, self::EMPTY, true) || preg_match(self::SPECIAL, $text) !== 1) {
            return $text;
        }

        return escapeshellarg($text);
    }

    /**
     * Definicja JSON w fladze -DTEMPLATE_JSON: apostrof, $ i ` jako ósemkowe kody napisu C. Flaga jest w skrypcie
     * w podwójnym cudzysłowie (bash wykonałby $( ) i ` `), w niej w pojedynczym (arduino-cli i shlex PlatformIO
     * dzielą po nim argumenty). Kompilator zamienia kody z powrotem — firmware dostaje ten sam JSON.
     */
    public static function defineText(string $text): string
    {
        return strtr($text, ["'" => '\\047', '$' => '\\044', '`' => '\\140']);
    }
}
