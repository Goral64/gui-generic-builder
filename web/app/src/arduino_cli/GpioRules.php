<?php

/**
 * GUI-Generic Builder
 * GpioRules.php — funkcje szablonów, które włączają opcję (pole „gpio” w builder.yaml)
 *
 * Format: "gpio": ["SuplaWts01Rx", "SuplaWts01Power"] — nazwy z enum FunctionNew w src/template/tasmota_functions.h
 * firmware. Funkcja może być w polu gpio kilku opcji, wtedy włącza je wszystkie.
 *
 * @author Goral64
 */

namespace arduino_cli;

use function array_diff;
use function array_keys;
use function array_values;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;

final class GpioRules
{
    /**
     * @param array<string, list<string>> $rules nazwa funkcji → opcje
     */
    public function __construct(private readonly array $rules = []) {}

    /**
     * Reguły z sekcji opcji builder.yaml.
     *
     * @param array<mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        $rules = [];
        foreach ($config as $content) {
            if (!is_array($content)) {
                continue;
            }
            foreach ($content as $option => $data) {
                if (!is_array($data) || !is_array($data['gpio'] ?? null)) {
                    continue;
                }
                foreach ($data['gpio'] as $function) {
                    if (!is_string($function) || preg_match('/^[A-Za-z_]\w*$/', $function) !== 1) {
                        continue;
                    }
                    $rules[$function] ??= [];
                    if (!in_array((string) $option, $rules[$function], true)) {
                        $rules[$function][] = (string) $option;
                    }
                }
            }
        }

        return new self($rules);
    }

    /**
     * Opcje włączane przez funkcję; null, gdy builder.yaml jej nie opisuje.
     *
     * @return list<string>|null
     */
    public function options(?string $function): ?array
    {
        return $function === null ? null : ($this->rules[$function] ?? null);
    }

    /**
     * Nazwy funkcji z pola gpio, których nie ma w enumie firmware (literówka albo funkcja usunięta z firmware).
     *
     * @param array<mixed> $enum kod → nazwa (EnumCpp)
     * @return list<string>
     */
    public function unknownFunctions(array $enum): array
    {
        return array_values(array_diff(array_keys($this->rules), $enum));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return $this->rules;
    }
}
