<?php

/**
 * GUI-Generic Builder
 * FeedbackSanitizer.php — usuwa dane dostępowe z pliku .dat zgłoszenia (niezależnie od czyszczenia w przeglądarce)
 * Początek pliku (GUID … e-mail, 586 B) ma ten sam układ we wszystkich wersjach GUI-Generic: pola o długości + 1 B.
 * Gdy układ pliku nie jest rozpoznany, dalsza część jest maskowana (maskUnknown).
 * Te same wartości zastępcze co ANONYMOUS w public/scripts/gg-sdg-converter.js.
 * @author Goral64
 */

namespace App\Converter;

use function array_map;
use function chr;
use function implode;
use function preg_match;
use function preg_replace_callback;
use function range;
use function str_pad;
use function str_repeat;
use function strlen;
use function substr;
use function substr_replace;

final class FeedbackSanitizer
{
    /** Pola początku pliku: nazwa => długość (pole zajmuje długość + 1 bajt). */
    private const FIELDS = [
        'GUID' => 16, 'AUTHKEY' => 16, 'WIFI_SSID' => 32, 'WIFI_PASS' => 64, 'LOGIN' => 32, 'LOGIN_PASS' => 64,
        'HOST_NAME' => 32, 'SUPLA_SERVER' => 65, 'SUPLA_EMAIL' => 256,
    ];
    public const PREFIX_SIZE = 586;
    public const MAX_SIZE = 16384;

    /** Wartości, które zostają w pliku o nierozpoznanym układzie: liczba do 6 znaków albo adres DS18B20. */
    private const SAFE_VALUE = '/^(?:[-+]?[0-9.]{1,6}|28[0-9A-F]{14})$/D';

    /**
     * @param bool $layoutKnown czy konwerter rozpoznał układ pliku (przeglądarka wyczyściła wtedy tokeny, linki i klucze)
     */
    public static function sanitize(string $dat, bool $layoutKnown): string
    {
        $replacement = [
            'GUID' => implode('', array_map(chr(...), range(0xA0, 0xAF))),
            'AUTHKEY' => implode('', array_map(chr(...), range(0xB0, 0xBF))),
            'HOST_NAME' => 'GUI-Generic',
            'SUPLA_SERVER' => 'svr0.supla.org',
        ];
        $offset = 0;
        foreach (self::FIELDS as $name => $length) {
            if ($offset + $length + 1 > strlen($dat)) {
                break;
            }
            $value = substr($replacement[$name] ?? '', 0, $length);
            $dat = substr_replace($dat, str_pad($value, $length + 1, "\0"), $offset, $length + 1);
            $offset += $length + 1;
        }

        return $layoutKnown ? $dat : substr($dat, 0, self::PREFIX_SIZE) . self::maskUnknown(substr($dat, self::PREFIX_SIZE));
    }

    /**
     * Zamienia na „x” wartości (rozdzielone zerem albo przecinkiem) oprócz SAFE_VALUE, bez zmiany długości — to samo
     * co maskUnknown() w public/scripts/gg-sdg-converter.js.
     */
    private static function maskUnknown(string $data): string
    {
        return (string) preg_replace_callback(
            '/[^\x00,]+/',
            static fn(array $match): string => preg_match(self::SAFE_VALUE, $match[0]) === 1
                ? $match[0] : str_repeat('x', strlen($match[0])),
            $data,
        );
    }
}
