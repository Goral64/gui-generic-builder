<?php

/**
 * GUI-Generic Builder
 * StoredOptions.php — opcje zapisanego zamówienia przy ponowieniu przez GUID
 *
 * Opcja, której nie ma już w builder.json, przechodzi na następcę wskazanego polem „replaces”
 * (np. "SUPLA_RGBW": { "replaces": ["SUPLA_CCT"] }); bez następcy trafia na listę brakujących — formularz
 * pokazuje ostrzeżenie zamiast gubić ją po cichu.
 *
 * @author Goral64
 */

namespace arduino_cli;

use function in_array;
use function is_string;

final readonly class StoredOptions
{
    /**
     * @param list<string>          $checked  opcje do zaznaczenia w formularzu (zapisane + następcy)
     * @param array<string, string> $replaced opcja zamówienia => następca
     * @param list<string>          $missing  opcje, których nie ma już w formularzu i nie mają następcy
     */
    private function __construct(
        public array $checked,
        public array $replaced,
        public array $missing,
    ) {}

    /**
     * @param array<mixed>          $stored       opcje zapisanego zamówienia
     * @param list<string>          $available    opcje obecne w formularzu (builder.json)
     * @param array<string, string> $replacements opcja wycofana => następca (pole „replaces”)
     * @param list<string>          $internal     flagi dokładane przez builder (bez checkboxów)
     */
    public static function resolve(array $stored, array $available, array $replacements, array $internal): self
    {
        $checked = [];
        $replaced = [];
        $missing = [];
        foreach ($stored as $option) {
            if (!is_string($option)) {
                continue;
            }
            $checked[] = $option;
            if (in_array($option, $available, true) || in_array($option, $internal, true)) {
                continue;
            }
            $successor = $replacements[$option] ?? null;
            if ($successor !== null && in_array($successor, $available, true)) {
                $replaced[$option] = $successor;
                if (!in_array($successor, $checked, true) && !in_array($successor, $stored, true)) {
                    $checked[] = $successor;
                }
            } else {
                $missing[] = $option;
            }
        }

        return new self($checked, $replaced, $missing);
    }
}
