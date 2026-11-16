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

use App\Sources\SourceMode;
use Config\Languages;
use arduino_cli\BoardCatalog;
use arduino_cli\Build;
use arduino_cli\PartitionDeclarations;

use function in_array;
use function preg_quote;
use function preg_replace;
use function str_contains;
use function str_starts_with;

use const DATA_DIR;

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
     * Zamówienie nie do skompilowania: rozmiar pamięci z innego układu albo spoza rdzenia, brak partycji OTA
     * albo tabeli partycji.
     */
    public function isInvalid(): bool
    {
        // Opcja z innego układu nie unieważnia zapisanego zamówienia — buildFlags() ją pomija (formularz jej nie przyjmie)
        return self::invalidFlashSize($this->order->getBoard(), $this->order->getFlashSize(), BoardCatalog::current())
            || $this->otaUnavailable() || $this->missingPartitionTable() || $this->partitionBlockedOptions() !== [];
    }

    /**
     * Tabela partycji zamówienia: tabela firmware ze źródeł trybu zamówienia albo schemat rdzenia z katalogu płytek.
     */
    public function partitionTable(): ?PartitionTable
    {
        $file = PartitionDeclarations::fileFromFlashSize($this->order->getBoard());
        if ($file === null) {
            return BoardCatalog::current()->partition($this->order->getBoard());
        }

        return PartitionTable::fromFile(DATA_DIR . '/github/' . SourceMode::fromOrderPath($this->order->getOptionsHash())->directory() . "/partitions/{$file}.csv");
    }

    /**
     * Aktualizacja przez sieć bez partycji OTA w tabeli — firmware nie miałby dokąd zapisać nowej wersji.
     */
    public function otaUnavailable(): bool
    {
        return in_array(PartitionTable::OTA_OPTION, $this->order->getOptions(), true) && $this->partitionTable()?->ota === false;
    }

    /**
     * @return list<string> opcje zamówienia niedostępne z jego pamięcią FLASH (pole „partitions” w builder.yaml)
     */
    public function partitionBlockedOptions(): array
    {
        return Options::get()->getPartitionRules()->unsupported($this->order->getOptions(), $this->order->getBoard());
    }

    /**
     * Tabela partycji firmware usunięta ze źródeł — bez niej powstałby firmware z domyślną tabelą płytki.
     */
    public function missingPartitionTable(): bool
    {
        return PartitionDeclarations::fileFromFlashSize($this->order->getBoard()) !== null && $this->partitionTable() === null;
    }

    /**
     * @return list<string> opcje zamówienia niedostępne na układzie płytki (pole „soc” w builder.json)
     */
    public function unsupportedOptions(): array
    {
        return Options::get()->getSocRules()->unsupported($this->order->getOptions(), BoardCatalog::current()->soc($this->order->getBoard()));
    }

    /**
     * Flagi kompilacji bez opcji niedostępnych na układzie płytki — zamówienie sprzed ograniczenia opcji do układów
     * (np. SUPLA_MQTT_SETTINGS tylko ESP32) kompiluje się bez niej, zamiast kończyć się błędem przy aktualizacji.
     * Polskie zamówienia sprzed 2026-10-06 nie mają flagi UI_LANGUAGE — dostają język z segmentu ścieżki.
     */
    public function buildFlags(): string
    {
        $flags = $this->order->getFlags();
        foreach ($this->unsupportedOptions() as $option) {
            $flags = (string) preg_replace('/ -D' . preg_quote($option, '/') . '(?=\\s|$)/', '', $flags);
        }
        if (!str_contains($flags, '-DUI_LANGUAGE=')) {
            $flags .= " '-DUI_LANGUAGE=\"" . Languages::orderLanguage($this->order->getOptionsHash()) . "\"'";
        }

        return $flags;
    }
}
