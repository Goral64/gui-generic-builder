<?php
/**
 * GUI-Generic Builder
 * Maintenance.php
 * @author Goral64
 * @create 23.02.2025 18:24
 */

namespace Config;

/**
 * Maintenance
 */
class Maintenance
{
    public static function set(bool $maintenance = false): void
    {
        if ($maintenance)
        {
            $lang = Languages::getCurrentLanguage();
            $message = self::getLocalizedMessage($lang);
            echo "<html lang='$lang'><head><meta http-equiv='content-type' content='text/html; charset=UTF-8'><title>GUI-Generic Builder</title></head><body><h3>{$message['title']}</h3><h5>{$message['message']}</h5></body></html>";
            exit;
        }
    }
    /**
     * @return array{title: string, message: string}
     */
    private static function getLocalizedMessage(string $lang = 'pl'): array
    {
        /** @var array<string, array{title: string, message: string}> $messages */
        $messages = [
            'pl' => [
                'title' => 'Przerwa techniczna',
                'message' => 'Przepraszamy za utrudnienia i prosimy o cierpliwość. Zapraszamy później.',
            ],
            'en' => [
                'title' => 'Technical Break',
                'message' => 'We apologize for the inconvenience and kindly ask for your patience. Please visit us later.',
            ],
            'de' => [
                'title' => 'Technische Pause',
                'message' => 'Wir entschuldigen uns für die Unannehmlichkeiten und bitten um Ihre Geduld. Bitte besuchen Sie uns später erneut.',
            ],
            'fr' => [
                'title' => 'Pause Technique',
                'message' => 'Nous vous présentons nos excuses pour le désagrément et vous remercions de votre patience. Revenez plus tard.',
            ],
            'es' => [
                'title' => 'Pausa Técnica',
                'message' => 'Disculpe las molestias y le pedimos amablemente su paciencia. Por favor, visítenos más tarde.',
            ],
        ];
        return $messages[$lang] ?? $messages['pl'];
    }
}
