<?php

/**
 * GUI-Generic Builder
 * ConverterFeedback.php — zgłoszenie problemu z konwersją konfiguracji starego GUI-Generic (/converter)
 * @author Goral64
 */

namespace App\Entity;

use App\Repository\ConverterFeedbackRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

use function is_resource;
use function is_string;
use function rewind;
use function stream_get_contents;
use function strlen;

#[ORM\Entity(repositoryClass: ConverterFeedbackRepository::class)]
#[ORM\Table(name: 'converter_feedback')]
#[ORM\Index(name: 'idx_converter_feedback_created', columns: ['created_at'])]
#[ORM\Index(name: 'idx_converter_feedback_ip', columns: ['ip_hash', 'created_at'])]
class ConverterFeedback
{
    public const STATUS_NEW = 'new';
    public const STATUS_HANDLED = 'handled';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $id;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'text')]
    private string $description;

    // Nick z forum Supli — opcjonalny kontakt
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $forumNick;

    // Plik .dat bez danych dostępowych (czyszczony w przeglądarce i ponownie na serwerze)
    #[ORM\Column(type: 'blob')]
    private mixed $datFile;

    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $datSize;

    #[ORM\Column(length: 16, nullable: true)]
    private ?string $generation;

    #[ORM\Column(length: 16, nullable: true)]
    private ?string $arch;

    #[ORM\Column(type: 'boolean')]
    private bool $actionTrigger;

    // Wynik konwersji z przeglądarki: lista kanałów, uwagi albo komunikat błędu
    /** @var array<mixed> */
    #[ORM\Column(type: 'json')]
    private array $result;

    #[ORM\Column(length: 32)]
    private string $builderVersion;

    #[ORM\Column(length: 5)]
    private string $lang;

    #[ORM\Column(length: 16)]
    private string $status = self::STATUS_NEW;

    // Skrót adresu IP (SHA-256 z solą) — tylko do limitu zgłoszeń
    #[ORM\Column(length: 64)]
    private string $ipHash;

    /**
     * @param array<mixed> $result
     */
    public function __construct(
        string $description,
        ?string $forumNick,
        string $datFile,
        ?string $generation,
        ?string $arch,
        bool $actionTrigger,
        array $result,
        string $builderVersion,
        string $lang,
        string $ipHash,
    ) {
        $this->createdAt = new DateTimeImmutable();
        $this->description = $description;
        $this->forumNick = $forumNick;
        $this->datFile = $datFile;
        $this->datSize = strlen($datFile);
        $this->generation = $generation;
        $this->arch = $arch;
        $this->actionTrigger = $actionTrigger;
        $this->result = $result;
        $this->builderVersion = $builderVersion;
        $this->lang = $lang;
        $this->ipHash = $ipHash;
    }

    public function getId(): int
    {
        return $this->id;
    }
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
    public function getDescription(): string
    {
        return $this->description;
    }
    public function getForumNick(): ?string
    {
        return $this->forumNick;
    }
    public function getDatSize(): int
    {
        return $this->datSize;
    }
    public function getGeneration(): ?string
    {
        return $this->generation;
    }
    public function getArch(): ?string
    {
        return $this->arch;
    }
    public function isActionTrigger(): bool
    {
        return $this->actionTrigger;
    }
    /** @return array<mixed> */
    public function getResult(): array
    {
        return $this->result;
    }
    public function getBuilderVersion(): string
    {
        return $this->builderVersion;
    }
    public function getLang(): string
    {
        return $this->lang;
    }
    public function getStatus(): string
    {
        return $this->status;
    }
    public function getIpHash(): string
    {
        return $this->ipHash;
    }

    /** Zawartość pliku — Doctrine zwraca BLOB jako strumień. */
    public function getDatFile(): string
    {
        if (is_resource($this->datFile)) {
            $content = stream_get_contents($this->datFile);
            rewind($this->datFile);

            return $content === false ? '' : $content;
        }

        return is_string($this->datFile) ? $this->datFile : '';
    }

    public function markHandled(): void
    {
        $this->status = self::STATUS_HANDLED;
    }
}
