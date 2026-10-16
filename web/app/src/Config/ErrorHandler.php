<?php
/**
 * GUI-Generic Builder
 * ErrorHandler.php
 * @author Goral64
 * @create 18.02.2025 20:49
 */

namespace Config;

use Throwable;

use function date;
use function dirname;
use function error_get_last;
use function error_log;
use function error_reporting;
use function get_class;
use function http_response_code;
use function ini_set;
use function print_r;
use function register_shutdown_function;
use function set_error_handler;
use function set_exception_handler;

use const E_ALL;
use const E_DEPRECATED;
use const E_NOTICE;

/**
 * ErrorHandler
 */
final class ErrorHandler
{
    public static function init(): void
    {
        ini_set('log_errors', '1');
        ini_set('error_log', dirname(dirname(__DIR__)) . '/log/php_error_' . date("d") . '.log');
        if(isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== "localhost") {
            ini_set('display_errors', '0');
            error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
            set_exception_handler(function(Throwable $exception)
            {
                error_log("[EXCEPTION] " . get_class($exception) . ": " . $exception->getMessage());
                error_log("[EXCEPTION TRACE]\n" . $exception->getTraceAsString());
                http_response_code(500);
                $lang = Languages::getCurrentLanguage();
                $message = self::getLocalizedMessage($lang);
                echo "<h1>{$message['title']}</h1>";
                echo "<p>{$message['message']}</p>";
                //echo "<!--\n" . $exception->getMessage() . "\n-->";
                exit;
            });
            set_error_handler(function($errno, $errstr, $errfile, $errline)
            {
                error_log("[ERROR][$errno] $errstr in $errfile:$errline");
                return false;
            });
            register_shutdown_function(function()
            {
                $error = error_get_last();
                if($error !== null) {
                    error_log("[FATAL ERROR] " . print_r($error, true));
                    //            echo "<p>Wystąpił błąd krytyczny:</p>";
                    //            echo "<pre>" . print_r($error, true) . "</pre>";
                }
            });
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
                'title' => 'Coś poszło nie tak!',
                'message' => 'Przepraszamy, ale coś poszło nie tak podczas przetwarzania Twojego żądania. Spróbuj ponownie później.',
            ],
            'en' => [
                'title' => 'Something went wrong!',
                'message' => 'Sorry, something went wrong while processing your request. Please try again later.',
            ],
            'de' => [
                'title' => 'Etwas ist schiefgelaufen!',
                'message' => 'Entschuldigung, bei der Verarbeitung Ihrer Anfrage ist etwas schiefgelaufen. Bitte versuchen Sie es später erneut.',
            ],
            'fr' => [
                'title' => 'Quelque chose a mal tourné !',
                'message' => 'Désolé, une erreur s\'est produite lors du traitement de votre demande. Veuillez réessayer plus tard.',
            ],
            'es' => [
                'title' => '¡Algo salió mal!',
                'message' => 'Lo sentimos, algo salió mal al procesar su solicitud. Por favor, inténtelo de nuevo más tarde.',
            ],
        ];
        return $messages[$lang] ?? $messages['pl'];
    }
}
