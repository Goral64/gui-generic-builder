<?php

/**
 * GUI-Generic Builder
 * CompileRun.php — pojedynczy przebieg kompilacji firmware (historia dla panelu)
 * Wpis zakłada app:build:started przed kompilacją, zamyka app:build:set-status po niej.
 * @author Goral64
 */

namespace App\Entity;

use App\Repository\CompileRunRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CompileRunRepository::class)]
#[ORM\Table(name: 'compile_runs')]
#[ORM\Index(name: 'idx_started_at', columns: ['started_at'])]
#[ORM\Index(name: 'idx_hash', columns: ['hash'])]
class CompileRun
{
    /** Kompilacja w toku */
    public const RESULT_RUNNING = 'running';

    /** Kompilatory w historii */
    public const ENGINE_ARDUINO = 'arduino-cli';
    public const ENGINE_PLATFORMIO = 'platformio';

    /** Firmware zbudowany */
    public const RESULT_OK = 'ok';

    /** Kompilacja zakończona błędem */
    public const RESULT_ERROR = 'error';

    /** Przebieg bez rozstrzygnięcia (np. kontener odtworzony w trakcie) */
    public const RESULT_UNKNOWN = 'unknown';

    /** Kompilacja przerwana w trakcie (proces zniknął, np. restart kontenera albo brak miejsca na dysku) */
    public const RESULT_INTERRUPTED = 'interrupted';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $id; // @phpstan-ignore property.onlyRead (wartość nadaje Doctrine przy zapisie)

    #[ORM\Column(length: 32)]
    private string $hash;

    #[ORM\Column(length: 40)]
    private string $builderVer = '';

    #[ORM\Column(length: 40)]
    private string $guiVer = '';

    // Wersja biblioteki SuplaDevice ze źródeł użytych do kompilacji
    #[ORM\Column(length: 20)]
    private string $suplaDeviceVer = '';

    #[ORM\Column(length: 10)]
    private string $lang = '';

    // Tryb źródeł: główny, test lub fork (jak w firmware_builds)
    #[ORM\Column(length: 20)]
    private string $mode = '';

    #[ORM\Column(length: 100)]
    private string $board = '';

    #[ORM\Column(length: 100)]
    private string $boardModel = '';

    // Czas zlecenia — data pliku zadania w kolejce
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $queuedAt = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $startedAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    #[ORM\Column(type: 'integer', nullable: true, options: ['unsigned' => true])]
    private ?int $durationSeconds = null;

    #[ORM\Column(length: 20)]
    private string $result = self::RESULT_RUNNING;

    // Źródło zlecenia: form / device_update / download (App\Monitoring\BuildSource); null = sprzed zapisu
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $source = null;

    // Kompilator: arduino-cli / platformio (drugi wiersz skryptu zadania); null = nieznany
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $engine = null;

    // MD5 znormalizowanego error.log — pozwala grupować powtarzające się błędy
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $errorSignature = null;

    public function __construct(string $hash)
    {
        $this->hash = $hash;
        $this->startedAt = new DateTimeImmutable();
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getHash(): string
    {
        return $this->hash;
    }

    public function getBuilderVer(): string
    {
        return $this->builderVer;
    }

    public function getGuiVer(): string
    {
        return $this->guiVer;
    }

    public function getSuplaDeviceVer(): string
    {
        return $this->suplaDeviceVer;
    }

    public function getLang(): string
    {
        return $this->lang;
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function getBoard(): string
    {
        return $this->board;
    }

    public function getBoardModel(): string
    {
        return $this->boardModel;
    }

    public function getQueuedAt(): ?DateTimeImmutable
    {
        return $this->queuedAt;
    }

    public function getStartedAt(): DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getDurationSeconds(): ?int
    {
        return $this->durationSeconds;
    }

    public function getResult(): string
    {
        return $this->result;
    }

    public function getErrorSignature(): ?string
    {
        return $this->errorSignature;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function setSource(?string $source): self
    {
        $this->source = $source;

        return $this;
    }

    public function getEngine(): ?string
    {
        return $this->engine;
    }

    public function setEngine(?string $engine): self
    {
        $this->engine = $engine;

        return $this;
    }

    public function isRunning(): bool
    {
        return $this->result === self::RESULT_RUNNING;
    }

    /**
     * Dane kompilacji przepisywane z firmware_builds przy zakładaniu wpisu.
     */
    public function describe(
        string $builderVer,
        string $guiVer,
        string $suplaDeviceVer,
        string $lang,
        string $mode,
        string $board,
        string $boardModel,
    ): self {
        $this->builderVer = $builderVer;
        $this->guiVer = $guiVer;
        $this->suplaDeviceVer = $suplaDeviceVer;
        $this->lang = $lang;
        $this->mode = $mode;
        $this->board = $board;
        $this->boardModel = $boardModel;

        return $this;
    }

    public function setQueuedAt(?DateTimeImmutable $queuedAt): self
    {
        $this->queuedAt = $queuedAt;

        return $this;
    }

    /**
     * Zamknięcie przebiegu — czas trwania liczony od startu.
     */
    public function finish(string $result, ?string $errorSignature = null): self
    {
        $this->finishedAt = new DateTimeImmutable();
        $this->durationSeconds = $this->finishedAt->getTimestamp() - $this->startedAt->getTimestamp();
        $this->result = $result;
        $this->errorSignature = $errorSignature;

        return $this;
    }
}
