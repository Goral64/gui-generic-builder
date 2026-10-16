<?php

/**
 * GUI-Generic Builder
 * UnknownSettingException.php — odwołanie do ustawienia spoza katalogu
 * @author Goral64
 */

namespace App\Settings;

final class UnknownSettingException extends \InvalidArgumentException
{
    public function __construct(string $key)
    {
        parent::__construct("Nieznane ustawienie: {$key}");
    }
}
