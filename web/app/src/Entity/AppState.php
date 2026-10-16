<?php

/**
 * GUI-Generic Builder
 * AppState.php — stan aplikacji w bazie (katalog Arduino, wynik synchronizacji źródeł, stan usług)
 * Encja opisuje tylko schemat — zapis i odczyt przez App\State\StateStore (DBAL, działa także przed kontenerem).
 * @author Goral64
 */

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'app_state')]
class AppState
{
    /** Nazwa stanu, np. arduino.cores */
    #[ORM\Id]
    #[ORM\Column(length: 64)]
    private string $name; // @phpstan-ignore property.onlyWritten (encja tylko dla schematu)

    /** Dane w postaci JSON */
    #[ORM\Column(type: 'text', length: 16777215)]
    private string $data; // @phpstan-ignore property.onlyWritten (encja tylko dla schematu)

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt; // @phpstan-ignore property.onlyWritten (encja tylko dla schematu)

    public function __construct(string $name, string $data)
    {
        $this->name = $name;
        $this->data = $data;
        $this->updatedAt = new DateTimeImmutable();
    }
}
