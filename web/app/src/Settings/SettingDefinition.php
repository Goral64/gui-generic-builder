<?php

/**
 * GUI-Generic Builder
 * SettingDefinition.php — definicja pojedynczego ustawienia runtime
 * @author Goral64
 */

namespace App\Settings;

use function str_contains;
use function strstr;

final readonly class SettingDefinition
{
    /**
     * @param string      $key      klucz w postaci „grupa.nazwa”
     * @param string      $label    etykieta w panelu
     * @param string      $default  wartość domyślna (pusta = brak)
     * @param bool        $secret   wartość szyfrowana w bazie i ukrywana w panelu
     * @param bool        $required brak wartości oznacza błąd konfiguracji
     * @param string|null $envVar   zmienna środowiskowa używana, dopóki w bazie nie ma wartości
     * @param string|null $pattern  dodatkowe wyrażenie regularne dla wartości
     */
    public function __construct(
        public string $key,
        public string $label,
        public SettingType $type = SettingType::Text,
        public string $default = '',
        public bool $secret = false,
        public bool $required = false,
        public ?string $envVar = null,
        public ?int $min = null,
        public ?int $max = null,
        public ?string $pattern = null,
        public string $help = '',
    ) {
        if (!str_contains($key, '.')) {
            throw new \InvalidArgumentException("Klucz ustawienia „{$key}” musi mieć postać grupa.nazwa");
        }
    }

    public function group(): string
    {
        return (string) strstr($this->key, '.', true);
    }
}
