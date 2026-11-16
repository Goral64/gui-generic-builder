<?php

/**
 * GUI-Generic Builder
 * OrderGuid.php — ponowienie zamówienia przez GUID
 *
 * GUID zamówienia to skrót jego opcji, płytki i języka. Sposób liczenia zmieniał się z wersjami buildera, więc
 * ponowienie zapisanego zamówienia bez zmian musi zachować jego dotychczasowy GUID — inaczej urządzenie, które
 * pyta o aktualizację pod starym GUID, nigdy by jej nie dostało.
 *
 * @author Goral64
 */

declare(strict_types=1);

namespace App\Firmware;

use arduino_cli\Build;
use Config\Languages;

use function basename;
use function count;
use function dirname;
use function explode;
use function is_string;
use function preg_match;
use function str_replace;
use function str_starts_with;
use function strtolower;
use function trim;

final class OrderGuid
{
    /**
     * Zapisane zamówienie, gdy formularz ($_POST) ponawia je przez GUID.
     */
    public static function stored(): ?Build
    {
        if (($_POST['board'] ?? '') !== 'GUID_DEFINED') {
            return null;
        }
        $guid = is_string($_POST['guid_definition'] ?? null) ? $_POST['guid_definition'] : '';
        $guid = strtolower(str_replace('-', '', trim($guid)));
        if (preg_match('/^[0-9a-f]{32}$/', $guid) !== 1) {
            return null;
        }

        return Hash::getFromMetaFile($guid)?->build;
    }

    /**
     * Ścieżka wersji z GUID zapisanego zamówienia albo null, gdy zamówienie dostaje własny GUID.
     * Ponowienie przez GUID bez zmiany parametrów zachowuje GUID zamówienia, także gdy zmienił się sposób jego
     * liczenia (zamówienia sprzed 2026-03-07 liczone z pustą definicją JSON zamiast '""', taktowanie w FQBN
     * zamówień ESP32 przed poprawką). Inny język lub inne opcje dają nowe zamówienie — to inne firmware.
     */
    public static function keptPath(Build $stored, Build $order): ?string
    {
        $storedGuid = basename($stored->getOptionsHash());
        if ($storedGuid === basename($order->getOptionsHash())) {
            return null;
        }
        $storedParts = explode('/', $stored->getOptionsHash());
        $same = $stored->getOptions() === $order->getOptions()
            && self::comparableBoard($stored->getBoard()) === self::comparableBoard($order->getBoard())
            && $stored->getJsonBoard() === $order->getJsonBoard()
            && self::comparableJson($stored->getJsonDefinition()) === self::comparableJson($order->getJsonDefinition())
            && $stored->getModePrefix() === $order->getModePrefix()
            && ($storedParts[count($storedParts) - 2] ?? '') === Languages::getCurrentLanguage();

        return $same ? dirname($order->getOptionsHash()) . '/' . $storedGuid : null;
    }

    private static function comparableBoard(string $board): string
    {
        return str_starts_with($board, 'esp8266:') ? $board : str_replace(',xtal=160', '', $board);
    }

    private static function comparableJson(string $jsonDefinition): string
    {
        return $jsonDefinition === '' ? '""' : $jsonDefinition;
    }
}
