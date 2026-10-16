<?php

/**
 * GUI-Generic Builder
 * Setting.php — ustawienie runtime zapisane w bazie (odczyt i zapis: App\Settings\SettingsProvider)
 * @author Goral64
 */

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'settings')]
class Setting
{
    // Klucz w postaci grupa.nazwa (App\Settings\SettingsCatalog)
    #[ORM\Id]
    #[ORM\Column(length: 100)]
    private string $name;

    // Wartość jawna lub zaszyfrowana (encrypted = true)
    #[ORM\Column(type: 'text', length: 65535)]
    private string $value;

    #[ORM\Column(options: ['default' => false])]
    private bool $encrypted;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    public function __construct(string $name, string $value, bool $encrypted = false)
    {
        $this->name      = $name;
        $this->value     = $value;
        $this->encrypted = $encrypted;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function getName(): string
    {
        return $this->name;
    }
    public function getValue(): string
    {
        return $this->value;
    }
    public function isEncrypted(): bool
    {
        return $this->encrypted;
    }
    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
