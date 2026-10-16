<?php
/**
 * GUI-Generic Builder
 * Languages.php
 * @author Goral64
 * @create 18.02.2025 20:47
 */

namespace Config;

use function defined;
use function explode;
use function header;
use function in_array;
use function is_string;
use function parse_url;
use function preg_match;
use function rtrim;
use function substr;
use function trim;

/**
 * Languages
 */
final class Languages
{
    public const SUPPORTED_LANGUAGES = ['pl', 'en', 'de', 'fr', 'es'];
    /**
     * Język firmware: segment ścieżki zamówienia, składnik GUID i flaga -DUI_LANGUAGE. SuplaDeviceGUI ma na razie tylko
     * teksty angielskie, więc zamówienia nie są dzielone według języka strony — ten sam zestaw opcji to jedno zamówienie.
     * Podział wraca po zwracaniu w firmwareLanguage() języka strony (getCurrentLanguage()).
     */
    public const FIRMWARE_LANGUAGE = 'en';
    private static string $currentLanguage = 'pl';
    private static bool $cookieSet = false;

    public static function firmwareLanguage(): string
    {
        return self::FIRMWARE_LANGUAGE;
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
        $acceptLanguages = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'pl';
        if(is_string($acceptLanguages)) {
            $languages = explode(',', $acceptLanguages);
            foreach($languages as $lang) {
                $languageCode = substr(trim($lang), 0, 2);
                if(in_array($languageCode, self::SUPPORTED_LANGUAGES)) {
                    self::$currentLanguage = $languageCode;
                }
            }
        }
        self::$currentLanguage = 'pl';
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
