<?php
/**
 * GUI-Generic Builder
 * Languages.php
 * @author Goral64
 * @create 18.02.2025 20:47
 */

namespace Config;

use App\Sources\OrderPath;

use function defined;
use function explode;
use function header;
use function in_array;
use function is_string;
use function parse_url;
use function preg_match;
use function rtrim;
use function strtolower;
use function substr;
use function trim;

/**
 * Languages
 */
final class Languages
{
    public const SUPPORTED_LANGUAGES = ['pl', 'en', 'de', 'fr', 'es'];
    private static string $currentLanguage = 'pl';
    private static bool $cookieSet = false;

    /**
     * Język firmware: segment ścieżki zamówienia, składnik GUID i flaga -DUI_LANGUAGE — język strony, jak w GUI-Generic.
     */
    public static function firmwareLanguage(): string
    {
        return self::getCurrentLanguage();
    }

    /**
     * Język firmware zapisanego zamówienia z segmentu ścieżki wersji. Pusty segment (zamówienia z 2025 r.) i nieznany
     * kod to pl — dawne zamówienia bez flagi UI_LANGUAGE były polskie.
     */
    public static function orderLanguage(string $optionsHash): string
    {
        $lang = OrderPath::parse($optionsHash)->lang ?? '';

        return in_array($lang, self::SUPPORTED_LANGUAGES, true) ? $lang : 'pl';
    }

    public static function getCurrentLanguage(): string
    {
        if(isset($_GET['lang']) && in_array($_GET['lang'], self::SUPPORTED_LANGUAGES, true)) {
            self::$currentLanguage = $_GET['lang'];
        }
        elseif(!isset($_COOKIE['lang'])) {
            self::detectLanguage();
        }
        elseif(in_array($_COOKIE['lang'], self::SUPPORTED_LANGUAGES, true)) {
            self::$currentLanguage = $_COOKIE['lang'];
        }

        if (!self::$cookieSet) {
            self::$cookieSet = true;
            setcookie('lang', self::$currentLanguage, [
                'expires' => time() + (30 * 24 * 60 * 60),
                'path' => '/',
                'httponly' => true,
                'secure' => true,
                'samesite' => 'Lax',
            ]);
        }
        return self::$currentLanguage;
    }

    private static function detectLanguage(): void
    {
        self::$currentLanguage = 'pl';
        $acceptLanguages = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'pl';
        if(is_string($acceptLanguages)) {
            // Pierwszy obsługiwany język z listy przeglądarki (kolejność według preferencji); żaden — pl
            $languages = explode(',', $acceptLanguages);
            foreach($languages as $lang) {
                $languageCode = strtolower(substr(trim($lang), 0, 2));
                if(in_array($languageCode, self::SUPPORTED_LANGUAGES, true)) {
                    self::$currentLanguage = $languageCode;
                    return;
                }
            }
        }
    }

    public static function switchIfNecessary(): void
    {
        if(isset($_GET["lang"])) {
            self::getCurrentLanguage();
            $requestUri = $_SERVER['REQUEST_URI'] ?? '';
            header("Location: " . self::redirectUrl(defined('BASEURL') ? (string) BASEURL : '/', is_string($requestUri) ? $requestUri : ''));
            exit();
        }
    }

    /**
     * Adres powrotu po zmianie języka — strona bieżącego trybu (/, /test/, /fork/, /fork-test/) według BASEURL
     * z punktu wejścia; dawniej zawsze /, co przenosiło z trybów pobocznych do głównego.
     * Ze strony konwertera konfiguracji wracamy na nią samą.
     */
    public static function redirectUrl(string $baseUrl, string $requestUri = ''): string
    {
        $path = parse_url($requestUri, PHP_URL_PATH);
        if (is_string($path) && preg_match('#^(/[a-z-]+)?/converter$#', $path) === 1) {
            return $path;
        }

        return rtrim($baseUrl, '/') . '/';
    }
}
