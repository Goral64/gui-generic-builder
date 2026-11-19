<?php

/**
 * GUI-Generic Builder
 * GpioRules.php — funkcje szablonów i opcje, które włączają (builder.yaml: pole „gpio” opcji i sekcja „GPIO”)
 *
 * Pole opcji: "gpio": ["SuplaWts01Rx", "SuplaWts01Power"] — nazwy z enum FunctionNew w src/template/tasmota_functions.h
 * firmware. Funkcja może być w polu gpio kilku opcji, wtedy włącza je wszystkie.
 * Sekcja GPIO: "noOption" — funkcje obsługiwane bez osobnej opcji (pin bez opcji, np. LedLink, I2C, wspólne SPI),
 * "ranges" — nazwa → liczba kolejnych kodów od niej (z nią włącznie), które oznaczają tę samą funkcję.
 *
 * @author Goral64
 */

namespace arduino_cli;

use function array_diff;
use function array_keys;
use function array_merge;
use function array_unique;
use function array_values;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function preg_match;

final class GpioRules
{
    public const SECTION = 'GPIO';

    /**
     * @param array<string, list<string>> $rules   nazwa funkcji → opcje
     * @param list<string>                $noOption funkcje bez opcji
     * @param array<string, int>          $ranges  nazwa funkcji → liczba kodów
     */
    public function __construct(
        private readonly array $rules = [],
        private readonly array $noOption = [],
        private readonly array $ranges = [],
    ) {}

    /**
     * Reguły z builder.yaml (sekcje opcji i sekcja GPIO).
     *
     * @param array<mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        $rules = [];
        foreach ($config as $section => $content) {
            if ($section === self::SECTION || !is_array($content)) {
                continue;
            }
            foreach ($content as $option => $data) {
                if (!is_array($data) || !is_array($data['gpio'] ?? null)) {
                    continue;
                }
                foreach ($data['gpio'] as $function) {
                    if (!self::isName($function)) {
                        continue;
                    }
                    $rules[$function] ??= [];
                    if (!in_array((string) $option, $rules[$function], true)) {
                        $rules[$function][] = (string) $option;
                    }
                }
            }
        }
        $gpio = is_array($config[self::SECTION] ?? null) ? $config[self::SECTION] : [];
        $noOption = [];
        foreach (is_array($gpio['noOption'] ?? null) ? $gpio['noOption'] : [] as $function) {
            if (self::isName($function) && !in_array($function, $noOption, true)) {
                $noOption[] = $function;
            }
        }
        $ranges = [];
        foreach (is_array($gpio['ranges'] ?? null) ? $gpio['ranges'] : [] as $function => $count) {
            if (self::isName($function) && is_int($count) && $count >= 2) {
                $ranges[$function] = $count;
            }
        }

        return new self($rules, $noOption, $ranges);
    }

    /**
     * @phpstan-assert-if-true string $function
     */
    private static function isName(mixed $function): bool
    {
        return is_string($function) && preg_match('/^[A-Za-z_]\w*$/', $function) === 1;
    }

    /**
     * Czy builder.yaml opisuje powiązania funkcji z opcjami. Wtedy wyznacza je wyłącznie firmware: funkcja spoza
     * pól gpio i GPIO.noOption nie ma obsługi w szablonie.
     */
    public function describes(): bool
    {
        return $this->rules !== [] || $this->noOption !== [];
    }

    /**
     * Opcje włączane przez funkcję: lista (pusta dla GPIO.noOption) albo null, gdy builder.yaml funkcji nie opisuje.
     *
     * @return list<string>|null
     */
    public function options(?string $function): ?array
    {
        if ($function === null) {
            return null;
        }
        if (isset($this->rules[$function])) {
            return $this->rules[$function];
        }

        return in_array($function, $this->noOption, true) ? [] : null;
    }

    /**
     * @return array<string, int> nazwa funkcji → liczba kolejnych kodów
     */
    public function ranges(): array
    {
        return $this->ranges;
    }

    /**
     * Nazwy funkcji z builder.yaml, których nie ma w enumie firmware (literówka albo funkcja usunięta z firmware).
     *
     * @param array<mixed> $enum kod → nazwa (EnumCpp)
     * @return list<string>
     */
    public function unknownFunctions(array $enum): array
    {
        $names = array_unique(array_merge(array_keys($this->rules), $this->noOption, array_keys($this->ranges)));

        return array_values(array_diff($names, $enum));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return $this->rules;
    }
}
