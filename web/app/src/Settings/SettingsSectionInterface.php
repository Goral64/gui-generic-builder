<?php

/**
 * GUI-Generic Builder
 * SettingsSectionInterface.php — sekcja katalogu ustawień (zbierana przez tag DI)
 * @author Goral64
 */

namespace App\Settings;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(self::TAG)]
interface SettingsSectionInterface
{
    public const TAG = 'app.settings_section';

    /**
     * Grupa ustawień (pierwsza część klucza).
     */
    public function getGroup(): string;

    /**
     * Kolejność grupy w panelu i na listach (rosnąco).
     */
    public function getPosition(): int;

    /**
     * Nazwa grupy wyświetlana w panelu.
     */
    public function getLabel(): string;

    /**
     * @return list<SettingDefinition>
     */
    public function getDefinitions(): array;
}
