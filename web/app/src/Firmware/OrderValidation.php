<?php

/**
 * GUI-Generic Builder
 * OrderValidation.php — czy zamówienie da się skompilować i z jakimi flagami
 *
 * Formularz blokuje niedozwolone połączenia, ale da się go ominąć, a zapisane zamówienia powstały według
 * dawniejszych reguł — te same kontrole obowiązują przy każdej rekompilacji.
 *
 * @author Goral64
 */

declare(strict_types=1);

namespace App\Firmware;

use arduino_cli\BoardCatalog;
use arduino_cli\Build;

use function str_starts_with;

final class OrderValidation
{
    public function __construct(
        private readonly Build $order,
    ) {}

    /**
     * Czy rozmiar pamięci pochodzi z innego układu niż wybrana płytka: ESP8266 ma opcję „eesz”, ESP32
     * „PartitionScheme”. Taka para daje FQBN odrzucane przez arduino-cli („invalid option”). Z katalogiem płytek
     * także rozmiar, którego rdzeń dla tej płytki nie ma (np. ESP8285 z 4 MB).
     */
    public static function invalidFlashSize(string $board, string $flashSize, ?BoardCatalog $catalog = null): bool
    {
        if ($board === '' || $flashSize === '') {
            return false;
        }

        return (str_starts_with($board, 'esp32:') && str_starts_with($flashSize, 'eesz='))
            || (str_starts_with($board, 'esp8266:') && str_starts_with($flashSize, 'PartitionScheme='))
            || $catalog?->coreHasFlashSize(BoardCatalog::baseFqbn($board), $flashSize) === false;
    }

    /**
     * Zamówienie nie do skompilowania: rozmiar pamięci z innego układu albo spoza rdzenia, albo opcja niedostępna
     * na układzie płytki.
     */
    public function isInvalid(): bool
    {
        return self::invalidFlashSize($this->order->getBoard(), $this->order->getFlashSize(), BoardCatalog::current()) || $this->unsupportedOptions() !== [];
    }

    /**
     * @return list<string> opcje zamówienia niedostępne na układzie płytki (pole „soc” w builder.json)
     */
    public function unsupportedOptions(): array
    {
        return Options::get()->getSocRules()->unsupported($this->order->getOptions(), BoardCatalog::current()->soc($this->order->getBoard()));
    }
}
