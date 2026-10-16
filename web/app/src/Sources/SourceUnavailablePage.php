<?php

/**
 * GUI-Generic Builder
 * SourceUnavailablePage.php — odpowiedź 503, gdy tryb nie ma źródeł GUI-Generic: brak ustawień (tryb główny)
 * albo repozytorium jeszcze się klonuje (każdy tryb po dodaniu ustawień)
 *
 * @author Goral64
 */

namespace App\Sources;

use Symfony\Component\HttpFoundation\Response;

use function htmlspecialchars;

final class SourceUnavailablePage
{
    /** Brak ustawień źródła (tryb główny) */
    public const MISSING = 'missing';

    /** Ustawienia są, repozytorium jeszcze niesklonowane */
    public const PREPARING = 'preparing';

    private const MESSAGES = [
        self::MISSING => [
            'pl' => ['Usługa niedostępna', 'Builder nie ma skonfigurowanych źródeł GUI-Generic. Gotowe firmware można nadal pobierać. Zapraszamy później.'],
            'en' => ['Service unavailable', 'The builder has no GUI-Generic sources configured. Existing firmware can still be downloaded. Please visit us later.'],
            'de' => ['Dienst nicht verfügbar', 'Für den Builder sind keine GUI-Generic-Quellen konfiguriert. Fertige Firmware kann weiterhin heruntergeladen werden. Bitte besuchen Sie uns später erneut.'],
            'fr' => ['Service indisponible', 'Aucune source GUI-Generic n’est configurée pour le builder. Les firmwares existants restent téléchargeables. Revenez plus tard.'],
            'es' => ['Servicio no disponible', 'El builder no tiene fuentes de GUI-Generic configuradas. El firmware existente aún se puede descargar. Por favor, visítenos más tarde.'],
        ],
        self::PREPARING => [
            'pl' => ['Przygotowanie źródeł', 'Trwa pobieranie źródeł GUI-Generic. Spróbuj ponownie za kilka minut.'],
            'en' => ['Preparing sources', 'GUI-Generic sources are being downloaded. Please try again in a few minutes.'],
            'de' => ['Quellen werden vorbereitet', 'Die GUI-Generic-Quellen werden heruntergeladen. Bitte versuchen Sie es in einigen Minuten erneut.'],
            'fr' => ['Préparation des sources', 'Les sources GUI-Generic sont en cours de téléchargement. Réessayez dans quelques minutes.'],
            'es' => ['Preparando las fuentes', 'Se están descargando las fuentes de GUI-Generic. Inténtelo de nuevo en unos minutos.'],
        ],
    ];

    public static function response(string $reason, string $lang): Response
    {
        $messages = self::MESSAGES[$reason] ?? self::MESSAGES[self::MISSING];
        [$title, $message] = $messages[$lang] ?? $messages['pl'];
        $lang = htmlspecialchars($lang);

        return new Response(
            "<!DOCTYPE html><html lang=\"{$lang}\"><head><meta charset=\"UTF-8\"><title>GUI-Generic Builder</title></head>"
            . "<body><h3>{$title}</h3><h5>{$message}</h5></body></html>",
            Response::HTTP_SERVICE_UNAVAILABLE,
            ['Retry-After' => '300'],
        );
    }
}
