<?php

namespace App\Controller;

use App\Sources\Changelog;
use Config\Languages;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

use function constant;
use function defined;
use function rtrim;
use function strtoupper;

/**
 * Strona listy zmian firmware (CHANGELOG.md ze źródeł bieżącego trybu: /, /test, /fork, /fork-test).
 * W trybie głównym źródła zmieniają się tylko z nową wersją firmware, więc lista odpowiada temu, co builder kompiluje.
 */
class ChangelogController extends AbstractController
{
    public function index(): Response
    {
        $lang = Languages::getCurrentLanguage();
        $changelog = defined('GUI_SOURCE_DIR') ? Changelog::fromSourceDir((string) constant('GUI_SOURCE_DIR'), $lang) : null;

        $paypalLang   = $lang === 'en' ? 'EN' : strtoupper(Languages::flag($lang));
        $paypalLocale = $lang === 'en' ? 'en_US' : $lang . '_' . $paypalLang;

        return $this->render('page/changelog.html.twig', [
            'lang'           => $lang,
            'baseUrl'        => BASEURL,
            'paypalLang'     => $paypalLang,
            'paypalLocale'   => $paypalLocale,
            'supportedLangs' => Languages::SUPPORTED_LANGUAGES,
            'isProduction'   => self::flag('PRODUCTION'),
            'isTest'         => self::flag('TEST'),
            'isFork'         => self::flag('FORK'),
            'langUrl'        => rtrim(BASEURL, '/') . '/changelog?lang=',
            'guiVersion'     => defined('GUI_VERSION') ? (string) constant('GUI_VERSION') : '',
            'changelog'      => $changelog,
        ], new Response(status: $changelog === null ? Response::HTTP_NOT_FOUND : Response::HTTP_OK));
    }

    /** Stała trybu z punktu wejścia (public/test.php itd.) — nie zawsze zdefiniowana. */
    private static function flag(string $name): bool
    {
        return defined($name) && (bool) constant($name);
    }
}
