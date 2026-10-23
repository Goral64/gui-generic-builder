<?php
/**
 * GUI-Generic Builder
 * Languages.php
 * @author Goral64
 * @create 18.02.2025 20:47
 */

namespace Config;

use App\Sources\OrderPath;
use App\Sources\SourceMode;

use function basename;
use function defined;
use function explode;
use function glob;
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
    public const SUPPORTED_LANGUAGES = ['pl', 'en', 'de', 'fr', 'es', 'it', 'cs'];
    /** Nazwy języków w tych językach — podpowiedź przy fladze */
    public const LANGUAGE_NAMES = [
        'pl' => 'Polski', 'en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français', 'es' => 'Español',
        'it' => 'Italiano', 'pt' => 'Português', 'cs' => 'Čeština', 'sk' => 'Slovenčina', 'nl' => 'Nederlands',
        'hu' => 'Magyar', 'ro' => 'Română', 'sl' => 'Slovenščina', 'lt' => 'Lietuvių', 'el' => 'Ελληνικά',
        'uk' => 'Українська', 'nb' => 'Norsk bokmål', 'az' => 'Azərbaycanca', 'vi' => 'Tiếng Việt',
    ];
    /** Flaga (kod kraju flag-icon-css) dla języków, których kod nie jest kodem kraju */
    private const FLAGS = ['en' => 'gb', 'cs' => 'cz', 'el' => 'gr', 'uk' => 'ua', 'sl' => 'si', 'nb' => 'no', 'vi' => 'vn'];
    /** Język firmware, gdy firmware nie ma tłumaczenia na język strony */
    private const FIRMWARE_FALLBACK = 'en';
    private static string $currentLanguage = 'pl';
    private static bool $cookieSet = false;
    /** @var array<string, list<string>> */
    private static array $firmwareLanguages = [];

    /**
     * Język firmware: segment ścieżki zamówienia, składnik GUID i flaga -DUI_LANGUAGE — język strony, jak w GUI-Generic,
     * a gdy firmware nie ma tłumaczenia na ten język — angielski.
     */
    public static function firmwareLanguage(): string
    {
        $lang = self::getCurrentLanguage();

        return in_array($lang, self::firmwareLanguages(), true) ? $lang : self::FIRMWARE_FALLBACK;
    }

    /**
     * Języki firmware bieżącego trybu: pliki src/src/language/<kod>.h w źródłach (firmware wybiera plik flagą
     * UI_LANGUAGE). Nowe tłumaczenie w SuplaDeviceGUI builder widzi sam, bez zmian w kodzie.
     *
     * @return list<string>
     */
    public static function firmwareLanguages(): array
    {
        $dir = (defined('DATA_DIR') ? (string) DATA_DIR : '') . '/github/' . SourceMode::current()->directory() . '/src/src/language';
        if (!isset(self::$firmwareLanguages[$dir])) {
            $languages = [];
            foreach (glob($dir . '/*.h') ?: [] as $file) {
                $code = basename($file, '.h');
                if (preg_match('/^[a-z]{2}$/', $code) === 1) {
                    $languages[] = $code;
                }
            }
            self::$firmwareLanguages[$dir] = $languages !== [] ? $languages : [self::FIRMWARE_FALLBACK];
        }

        return self::$firmwareLanguages[$dir];
    }

    public static function flag(string $lang): string
    {
        return self::FLAGS[$lang] ?? $lang;
    }

    public static function name(string $lang): string
    {
        return self::LANGUAGE_NAMES[$lang] ?? $lang;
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
     * Ze strony konwertera konfiguracji i listy zmian wracamy na nią samą.
     */
    public static function redirectUrl(string $baseUrl, string $requestUri = ''): string
    {
        $path = parse_url($requestUri, PHP_URL_PATH);
        if (is_string($path) && preg_match('#^(/[a-z-]+)?/(converter|changelog)$#', $path) === 1) {
            return $path;
        }

        return rtrim($baseUrl, '/') . '/';
    }
}
