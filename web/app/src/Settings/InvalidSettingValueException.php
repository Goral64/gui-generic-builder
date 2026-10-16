<?php

/**
 * GUI-Generic Builder
 * InvalidSettingValueException.php — wartość ustawienia nie przeszła walidacji
 * @author Goral64
 */

namespace App\Settings;

final class InvalidSettingValueException extends \InvalidArgumentException
{
    public function __construct(
        public readonly SettingDefinition $definition,
        public readonly string $reason,
    ) {
        parent::__construct("{$definition->label} ({$definition->key}): {$reason}");
    }
}
