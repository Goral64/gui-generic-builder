<?php

/**
 * GUI-Generic Builder
 * SocRules.php — opcje dostępne tylko na wybranych układach (pole „soc” w builder.json)
 *
 * Format: "soc": { "only": ["esp32"] } albo "soc": { "exclude": ["esp32c3"] }; brak pola = opcja dostępna wszędzie.
 * Przy obu listach naraz obowiązuje „only”. Nieznane identyfikatory układów są pomijane.
 *
 * @author Goral64
 */

namespace arduino_cli;

use App\Firmware\Soc;

use function array_filter;
use function array_values;
use function error_log;
use function in_array;
use function is_array;
use function is_string;
use function sprintf;
use function strtolower;

final class SocRules
{
    /** Konkretne powody blokady (tekst do tłumaczenia, %s = nazwa układu); pozostałe opcje dostają powód ogólny */
    public const REASONS = [
        'SUPLA_ETH01_LAN8720' => '%s nie ma wbudowanego kontrolera Ethernet (EMAC).',
        'SUPLA_WT32_ETH01_LAN8720' => '%s nie ma wbudowanego kontrolera Ethernet (EMAC).',
    ];

    public const GENERIC_REASON = 'Opcja niedostępna dla układu %s.';

    /**
     * @param array<string, array{only: list<string>}|array{exclude: list<string>}> $rules
     */
    public function __construct(private readonly array $rules = []) {}

    /**
     * Reguły z sekcji opcji builder.json.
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
                if (!is_array($data) || !is_array($data['soc'] ?? null)) {
                    continue;
                }
                $rule = self::normalize((string) $option, $data['soc']);
                if ($rule !== null) {
                    $rules[(string) $option] = $rule;
                }
            }
        }

        return new self($rules);
    }

    /**
     * @param array<mixed> $soc
     * @return array{only: list<string>}|array{exclude: list<string>}|null
     */
    private static function normalize(string $option, array $soc): ?array
    {
        $only = self::ids($soc['only'] ?? null);
        $exclude = self::ids($soc['exclude'] ?? null);
        if ($only !== null) {
            if ($exclude !== null) {
                error_log("builder.json: opcja {$option} ma w polu soc jednocześnie only i exclude — obowiązuje only");
            }

            return ['only' => $only];
        }

        return $exclude !== null ? ['exclude' => $exclude] : null;
    }

    /**
     * @return list<string>|null null, gdy listy nie ma albo jest pusta
     */
    private static function ids(mixed $list): ?array
    {
        if (!is_array($list)) {
            return null;
        }
        $ids = [];
        foreach ($list as $id) {
            if (is_string($id) && $id !== '') {
                $ids[] = strtolower($id);
            }
        }

        return $ids !== [] ? $ids : null;
    }

    /**
     * Czy opcja jest dostępna na układzie; nieznany układ (pusty identyfikator) niczego nie blokuje.
     */
    public function allows(string $option, string $soc): bool
    {
        $rule = $this->rules[$option] ?? null;
        if ($rule === null || $soc === '') {
            return true;
        }
        if (isset($rule['only'])) {
            return in_array($soc, $rule['only'], true);
        }

        return !in_array($soc, $rule['exclude'], true);
    }

    /**
     * @param array<mixed> $options
     * @return list<string> opcje niedostępne na układzie
     */
    public function unsupported(array $options, string $soc): array
    {
        return array_values(array_filter(
            $options,
            fn($option): bool => is_string($option) && !$this->allows($option, $soc),
        ));
    }

    /**
     * @return array<string, array{only: list<string>}|array{exclude: list<string>}>
     */
    public function rules(): array
    {
        return $this->rules;
    }

    /**
     * Przetłumaczony powód blokady opcji z nazwą układu.
     */
    public function reason(string $option, string $soc): string
    {
        return sprintf(self::reasonTemplate($option), Soc::label($soc));
    }

    /**
     * Przetłumaczony wzorzec powodu (%s = nazwa układu) — dla JS.
     */
    public static function reasonTemplate(string $option): string
    {
        return F(self::REASONS[$option] ?? self::GENERIC_REASON);
    }
}
