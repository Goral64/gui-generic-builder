<?php

namespace App\Firmware;

class Guid
{
    public static function clean(string $guid): string
    {
        return strtolower((string) preg_replace("/[^0-9A-Fa-f]+/", "", $guid));
    }

    public static function verify(string $guid): bool
    {
        return strlen(Guid::clean($guid)) == 32;
    }

    public static function format(string $guid, ?bool $hyphen = false, ?bool $upper = false, ?bool $brackets = false): string
    {
        $guid = Guid::clean($guid);
        $guid = $upper ? strtoupper($guid) : strtolower($guid);
        $guid = $hyphen ? join('-', [substr($guid, 0, 8),substr($guid, 8, 4),substr($guid, 12, 4),substr($guid, 16, 4),substr($guid, 20)]) : $guid;
        return $brackets ? "\{$guid\}" : $guid;
    }

}
