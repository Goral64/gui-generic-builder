<?php

namespace App\Controller;

use App\Converter\FeedbackSanitizer;
use App\Entity\ConverterFeedback;
use App\Firmware\Options;
use App\Notification\AdminNotifier;
use App\Panel\Panel;
use App\Repository\ConverterFeedbackRepository;
use App\Security\RecaptchaVerifier;
use Config\Languages;
use DateTimeImmutable;
use Throwable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function arduino_cli\F;
use function base64_decode;
use function constant;
use function defined;
use function hash;
use function in_array;
use function is_array;
use function is_bool;
use function is_string;
use function json_decode;
use function json_encode;
use function mb_strlen;
use function mb_substr;
use function rtrim;
use function sprintf;
use function strlen;
use function strtolower;
use function substr;
use function trim;

/**
 * Strona konwertera konfiguracji GUI-Generic (.dat) → SuplaDeviceGUI (.tar).
 * Konwersja odbywa się w przeglądarce (public/scripts/gg-sdg-converter.js) — plik nie trafia na serwer.
 * Wyjątek: zgłoszenie problemu (/converter/feedback) — plik bez danych dostępowych, za zgodą użytkownika.
 */
class ConverterController extends AbstractController
{
    /** Teksty używane przez skrypt strony (tabela kanałów, podsumowanie, zgłoszenie). */
    private const SCRIPT_TEXTS = [
        'CONV_GENERATION', 'CONV_ARCH', 'CONV_HOST_NAME', 'CONV_SSID', 'CONV_WIFI_PASS', 'CONV_SERVER', 'CONV_EMAIL',
        'CONV_LOGIN', 'CONV_SET', 'CONV_NOT_SET', 'CONV_CHANNEL', 'CONV_GG', 'CONV_SDG', 'CONV_TRANSFERRED',
        'CONV_NOT_TRANSFERRED', 'CONV_NEW_CHANNEL', 'CONV_CREDENTIALS_ONLY', 'CONV_NO_CHANNELS', 'CONV_READ_ERROR',
        'CONV_FB_SENDING', 'CONV_FB_SENT', 'CONV_FB_FILE_SIZE', 'CONV_FB_ERR_DESCRIPTION', 'CONV_FB_ERR_CONSENT', 'CONV_FB_ERR_SEND',
        'CONV_VERSION', 'CONV_MOVED_TO',
    ];

    /** Parametry wstawia skrypt strony — w tekście zostają znaczniki {nazwa} */
    private const SCRIPT_PLACEHOLDERS = ['version' => '{version}', 'firmware' => '{firmware}', 'number' => '{number}'];

    /** Limit zgłoszeń z jednego adresu na godzinę. */
    private const FEEDBACK_PER_HOUR = 5;
    private const DESCRIPTION_MAX = 4000;
    private const NICK_MAX = 64;
    private const RESULT_MAX = 65536;

    public function __construct(
        private readonly RecaptchaVerifier $recaptcha,
        private readonly ConverterFeedbackRepository $feedback,
        private readonly AdminNotifier $notifier,
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
        /** @var \Closure(): Options — opcje czytane ze źródeł dopiero przy pierwszym użyciu */
        #[AutowireServiceClosure(Options::class)]
        private readonly \Closure $options,
    ) {}

    public function index(): Response
    {
        $lang = Languages::getCurrentLanguage();

        $texts = [];
        foreach (self::SCRIPT_TEXTS as $key) {
            $texts[$key] = F(self::translationKey($key), self::SCRIPT_PLACEHOLDERS);
        }

        $paypalLang   = $lang === 'en' ? 'EN' : strtoupper(Languages::flag($lang));
        $paypalLocale = $lang === 'en' ? 'en_US' : $lang . '_' . $paypalLang;

        return $this->render('page/converter.html.twig', [
            'lang'           => $lang,
            'baseUrl'        => BASEURL,
            'paypalLang'     => $paypalLang,
            'paypalLocale'   => $paypalLocale,
            'supportedLangs' => Languages::SUPPORTED_LANGUAGES,
            'isProduction'   => self::flag('PRODUCTION'),
            'isTest'         => self::flag('TEST'),
            'isFork'         => self::flag('FORK'),
            'config'         => [
                'lang'             => $lang,
                'langUrl'          => rtrim(BASEURL, '/') . '/converter?lang=',
                'feedbackUrl'      => rtrim(BASEURL, '/') . '/converter/feedback',
                'recaptchaSiteKey' => $this->recaptcha->isEnabled() ? $this->recaptcha->siteKey() : '',
                'texts'            => $texts,
                'optionNames'      => $this->optionNames(),
            ],
        ]);
    }

    /**
     * Nazwy opcji z formularza w języku strony (opcja => nazwa) do listy opcji wymaganych przez wynik konwersji.
     * Bez źródeł firmware lista zostaje pusta — strona pokaże wtedy same symbole opcji.
     *
     * @return array<string, string>
     */
    private function optionNames(): array
    {
        try {
            $available = ($this->options)()->getAvailable();
        } catch (Throwable) {
            return [];
        }
        $names = [];
        foreach (is_array($available) ? $available : [] as $category) {
            foreach (is_array($category) ? $category : [] as $name => $label) {
                if (is_string($label) && $label !== '') {
                    $names[(string) $name] = $label;
                }
            }
        }

        return $names;
    }

    /**
     * Zgłoszenie problemu z konwersją: opis, opcjonalny nick z forum, plik .dat bez danych dostępowych i wynik
     * konwersji z przeglądarki. Serwer ponownie czyści plik (dane dostępowe,
     * a przy nieznanym układzie także resztę) i ogranicza liczbę zgłoszeń.
     */
    public function feedback(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->feedbackError('CONV_FB_ERR_SEND', Response::HTTP_BAD_REQUEST);
        }

        $description = trim(is_string($data['description'] ?? null) ? $data['description'] : '');
        if ($description === '' || mb_strlen($description) > self::DESCRIPTION_MAX) {
            return $this->feedbackError('CONV_FB_ERR_DESCRIPTION', Response::HTTP_BAD_REQUEST);
        }
        $nick = trim(is_string($data['forumNick'] ?? null) ? $data['forumNick'] : '');
        $dat = base64_decode(is_string($data['dat'] ?? null) ? $data['dat'] : '', true);
        if ($dat === false || strlen($dat) < FeedbackSanitizer::PREFIX_SIZE || strlen($dat) > FeedbackSanitizer::MAX_SIZE) {
            return $this->feedbackError('CONV_FB_ERR_SEND', Response::HTTP_BAD_REQUEST);
        }
        $result = is_array($data['result'] ?? null) ? $data['result'] : [];
        if (strlen((string) json_encode($result)) > self::RESULT_MAX) {
            return $this->feedbackError('CONV_FB_ERR_SEND', Response::HTTP_BAD_REQUEST);
        }

        if (!$this->recaptcha->verify(is_string($data['captcha'] ?? null) ? $data['captcha'] : '', $request->getClientIp())) {
            return $this->feedbackError('CONV_FB_ERR_SEND', Response::HTTP_FORBIDDEN);
        }
        $ipHash = hash('sha256', $this->secret . '|' . (string) $request->getClientIp());
        if ($this->feedback->countSince($ipHash, new DateTimeImmutable('-1 hour')) >= self::FEEDBACK_PER_HOUR) {
            return $this->feedbackError('CONV_FB_ERR_LIMIT', Response::HTTP_TOO_MANY_REQUESTS);
        }

        $lang = is_string($data['lang'] ?? null) && in_array($data['lang'], Languages::SUPPORTED_LANGUAGES, true)
            ? $data['lang'] : 'pl';
        $generation = self::shortText($data['generation'] ?? null);
        $entry = new ConverterFeedback(
            $description,
            $nick === '' ? null : mb_substr($nick, 0, self::NICK_MAX),
            FeedbackSanitizer::sanitize($dat, $generation !== null),
            $generation,
            self::shortText($data['arch'] ?? null),
            is_bool($data['actionTrigger'] ?? null) && $data['actionTrigger'],
            $result,
            defined('BUILDER_VERSION') ? (string) constant('BUILDER_VERSION') : '',
            $lang,
            $ipHash,
        );
        $this->feedback->save($entry);

        $this->notifier->notify(
            sprintf('Zgłoszenie konwertera #%d', $entry->getId()),
            sprintf(
                "Nowe zgłoszenie problemu z konwerterem konfiguracji.\n\nNick z forum: %s\n"
                . "Wersja pliku: %s, procesor: %s, Action Trigger: %s\nBuilder: %s, konwerter: %s, język: %s\n\nOpis:\n%s\n\nPanel: %s%s/konwerter/%d\n",
                $entry->getForumNick() ?? '—',
                $entry->getGeneration() ?? '?',
                $entry->getArch() ?? '?',
                $entry->isActionTrigger() ? 'tak' : 'nie',
                $entry->getBuilderVersion(),
                self::shortText($result['converterVersion'] ?? null) ?? '?',
                $lang,
                $description,
                $request->getSchemeAndHttpHost(),
                Panel::PATH_PREFIX,
                $entry->getId(),
            ),
        );

        return new JsonResponse(['ok' => true, 'id' => $entry->getId()]);
    }

    private function feedbackError(string $key, int $status): JsonResponse
    {
        return new JsonResponse(['error' => F(self::translationKey($key))], $status);
    }

    /**
     * Klucz tłumaczenia tekstu skryptu: CONV_FB_SENT → converter.fb_sent.
     */
    private static function translationKey(string $key): string
    {
        return 'converter.' . strtolower(substr($key, 5));
    }

    private static function shortText(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? mb_substr($value, 0, 16) : null;
    }

    /** Stała trybu z punktu wejścia (public/test.php itd.) — nie zawsze zdefiniowana. */
    private static function flag(string $name): bool
    {
        return defined($name) && (bool) constant($name);
    }
}
