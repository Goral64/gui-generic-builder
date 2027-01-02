<?php

/**
 * GUI-Generic Builder
 * DeviceRequestFailure.php — nieudane odpowiedzi na pytanie urządzenia o aktualizację i pobrania bez pliku
 * Jeden wiersz na zamówienie, wersję firmware i wynik; powtórzenia zwiększają licznik.
 * @author Goral64
 */

namespace App\Entity;

use App\Repository\DeviceRequestFailureRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DeviceRequestFailureRepository::class)]
#[ORM\Table(name: 'device_request_failures')]
#[ORM\UniqueConstraint(name: 'uq_device_request_failure', columns: ['hash', 'gui_ver', 'result'])]
#[ORM\Index(name: 'idx_device_request_last', columns: ['last_at'])]
class DeviceRequestFailure
{
    /** Urządzenie pyta o zamówienie, którego builder nie zna */
    public const RESULT_UNKNOWN = 'UNKNOWN';

    /** Nowa wersja zamówienia nie kompiluje się */
    public const RESULT_ERROR = 'ERROR';

    /** Pobranie firmware, którego pliku nie ma na dysku */
    public const RESULT_NO_FILE = 'NO_FILE';

    private const LABELS = [
        self::RESULT_UNKNOWN => 'nieznane zamówienie',
        self::RESULT_ERROR => 'błąd kompilacji nowej wersji',
        self::RESULT_NO_FILE => 'pobranie: brak pliku firmware',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $id; // @phpstan-ignore property.unused (klucz nadaje baza)

    #[ORM\Column(length: 32)]
    private string $hash;

    // Wersja firmware na urządzeniu; pusta przy pobraniu (adres pobrania jej nie zawiera)
    #[ORM\Column(length: 40)]
    private string $guiVer;

    #[ORM\Column(length: 10)]
    private string $result;

    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $attempts = 1;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $firstAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $lastAt;

    public function __construct(string $hash, string $guiVer, string $result)
    {
        $this->hash = $hash;
        $this->guiVer = $guiVer;
        $this->result = $result;
        $this->firstAt = $this->lastAt = new DateTimeImmutable();
    }

    public static function isFailure(string $result): bool
    {
        return isset(self::LABELS[$result]);
    }

    public function getHash(): string
    {
        return $this->hash;
    }

    public function getGuiVer(): string
    {
        return $this->guiVer;
    }

    public function getResult(): string
    {
        return $this->result;
    }

    public function getLabel(): string
    {
        return self::LABELS[$this->result] ?? $this->result;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getFirstAt(): DateTimeImmutable
    {
        return $this->firstAt;
    }

    public function getLastAt(): DateTimeImmutable
    {
        return $this->lastAt;
    }
}
