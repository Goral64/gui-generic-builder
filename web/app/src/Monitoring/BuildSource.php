<?php

/**
 * GUI-Generic Builder
 * BuildSource.php — skąd pochodzi zlecenie kompilacji: ręczne zamówienie czy automatyczna rekompilacja
 * @author Goral64
 */

namespace App\Monitoring;

final class BuildSource
{
    /** Ręczne zamówienie w formularzu na stronie */
    public const FORM = 'form';

    /** Automatycznie: urządzenie zapytało o aktualizację (?firmware=…&ver=…) i jest nowsza wersja GUI */
    public const DEVICE_UPDATE = 'device_update';

    /** Automatycznie: pobranie firmware, od którego zamówienia wyszła nowa wersja GUI */
    public const DOWNLOAD = 'download';

    private const LABELS = [
        self::FORM => 'formularz',
        self::DEVICE_UPDATE => 'aktualizacja z urządzenia',
        self::DOWNLOAD => 'pobranie',
    ];

    public static function label(?string $source): string
    {
        return $source === null ? '—' : (self::LABELS[$source] ?? $source);
    }

    public static function isAutomatic(?string $source): bool
    {
        return $source === self::DEVICE_UPDATE || $source === self::DOWNLOAD;
    }
}
