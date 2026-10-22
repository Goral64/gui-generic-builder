<?php

namespace App\Controller;

use Config\Languages;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

use function strtoupper;

/**
 * Kontroler strony firmware ESP Web Tools.
 * Zastępuje EspWebToolsAction + EspWebToolsPage (Etap 4 migracji do Symfony).
 */
class EspWebToolsController extends AbstractController
{
    public function index(): Response
    {
        $lang = Languages::getCurrentLanguage();

        $paypalLang   = $lang === 'en' ? 'EN' : strtoupper(Languages::flag($lang));
        $paypalLocale = $lang === 'en' ? 'en_US' : $lang . '_' . $paypalLang;

        $title = 'GUI-Generic Firmware'
            . (defined('PRODUCTION') && !PRODUCTION ? ' [DEV]' : '')
            . (defined('TEST') && TEST ? ' [TEST]' : '')
            . (defined('FORK') && FORK ? ' [FORK]' : '');

        return $this->render('page/firmware.html.twig', [
            'title'        => $title,
            'lang'         => $lang,
            'paypalLang'   => $paypalLang,
            'paypalLocale' => $paypalLocale,
            'supportedLangs' => Languages::SUPPORTED_LANGUAGES,
            'isProduction' => defined('PRODUCTION') && PRODUCTION,
            'isTest'       => defined('TEST') && TEST,
            'isFork'       => defined('FORK') && FORK,
            // Adresy bieżącego trybu (/, /test, /fork, /fork-test) — dawniej zawsze tryb główny
            'config'       => [
                'submitUrl' => BASEURL,
                'langUrl'   => BASEURL . '?lang=',
            ],
        ]);
    }
}
