<?php

/**
 * GUI-Generic Builder
 * LocaleSubscriber.php — język żądania (tłumaczenia Symfony) według języka strony (?lang, ciasteczko, przeglądarka)
 *
 * @author Goral64
 */

namespace App\EventSubscriber;

use Config\Languages;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class LocaleSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        // Priorytet 20 — przed LocaleListener (16), który przekazuje język translatorowi
        return [
            KernelEvents::REQUEST => ['onRequest', 20],
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        $event->getRequest()->setLocale(Languages::getCurrentLanguage());
    }
}
