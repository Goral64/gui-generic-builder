<?php
/**
 * GUI-Generic Builder
 * FirmwareBuildVersion.php — pojedyncza skompilowana wersja firmware dla danego hasha
 * @author Goral64
 */

namespace App\Entity;

use App\Repository\FirmwareBuildVersionRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FirmwareBuildVersionRepository::class)]
#[ORM\Table(name: 'firmware_build_versions')]
#[ORM\UniqueConstraint(name: 'uq_path', columns: ['path'])]
#[ORM\UniqueConstraint(name: 'uq_version', columns: ['hash', 'builder_ver', 'gui_ver', 'lang', 'test_mode'])]
#[ORM\Index(name: 'idx_hash', columns: ['hash'])]
class FirmwareBuildVersion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $id;

    // Hash MD5 opcji firmware — klucz obcy do firmware_builds
    #[ORM\Column(length: 32)]
    private string $hash;

    #[ORM\ManyToOne(targetEntity: FirmwareBuild::class, inversedBy: 'versions')]
    #[ORM\JoinColumn(name: 'hash', referencedColumnName: 'hash', onDelete: 'CASCADE')]
    private FirmwareBuild $build;

    #[ORM\Column(length: 40, options: ['default' => ''])]
    private string $builderVer = '';

    #[ORM\Column(length: 40, options: ['default' => ''])]
    private string $guiVer = '';

    #[ORM\Column(length: 10, options: ['default' => 'pl'])]
    private string $lang = 'pl';

    #[ORM\Column(options: ['default' => false])]
    private bool $testMode = false;

    // Ścieżka katalogu kompilacji relative do DATA_DIR, np. bv6.1/gv26.03.10/pl/abc123
    #[ORM\Column(length: 150, options: ['default' => ''])]
    private string $path = '';

    // wait | building | ready | error | outdated
    #[ORM\Column(length: 20, options: ['default' => 'wait'])]
    private string $status = 'wait';

    // MD5 znormalizowanego error.log — do deduplikacji powiadomień email
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $errorSignature = null;

    // Pełna treść error.log zapisana tuż po kompilacji — plik na dysku usuwa później app:maintenance:clear-errors
    #[ORM\Column(type: 'text', length: 16777215, nullable: true)]
    private ?string $errorLog = null;

    // Wyjście kompilacji (status.log) — dane w bazie, docelowo zamiast pliku w katalogu wersji
    #[ORM\Column(type: 'text', length: 16777215, nullable: true)]
    private ?string $statusLog = null;

    // Źródło ostatniego zlecenia: form / device_update / download (App\Monitoring\BuildSource); null = sprzed zapisu
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $buildSource = null;

    // Skrypt kompilacji (cmd.sh) — dane w bazie, docelowo zamiast pliku w katalogu wersji
    #[ORM\Column(type: 'text', length: 16777215, nullable: true)]
    private ?string $buildScript = null;

    // Licznik pobrań pliku binarnego
    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    private int $downloads = 0;

    // Licznik instalacji OTA
    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    private int $installs = 0;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): int { return $this->id; }

    public function getHash(): string { return $this->hash; }
    public function setHash(string $hash): static { $this->hash = $hash; return $this; }

    public function getBuild(): FirmwareBuild { return $this->build; }
    public function setBuild(FirmwareBuild $build): static { $this->build = $build; return $this; }

    public function getBuilderVer(): string { return $this->builderVer; }
    public function setBuilderVer(string $builderVer): static { $this->builderVer = $builderVer; return $this; }

    public function getGuiVer(): string { return $this->guiVer; }
    public function setGuiVer(string $guiVer): static { $this->guiVer = $guiVer; return $this; }

    public function getLang(): string { return $this->lang; }
    public function setLang(string $lang): static { $this->lang = $lang; return $this; }

    public function isTestMode(): bool { return $this->testMode; }
    public function setTestMode(bool $testMode): static { $this->testMode = $testMode; return $this; }

    public function getPath(): string { return $this->path; }
    public function setPath(string $path): static { $this->path = $path; return $this; }

    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): static { $this->status = $status; return $this; }

    public function getErrorSignature(): ?string { return $this->errorSignature; }
    public function setErrorSignature(?string $errorSignature): static { $this->errorSignature = $errorSignature; return $this; }

    public function getErrorLog(): ?string { return $this->errorLog; }
    public function setErrorLog(?string $errorLog): static { $this->errorLog = $errorLog; return $this; }

    public function getStatusLog(): ?string { return $this->statusLog; }
    public function setStatusLog(?string $statusLog): static { $this->statusLog = $statusLog; return $this; }

    public function getBuildSource(): ?string { return $this->buildSource; }
    public function setBuildSource(?string $buildSource): static { $this->buildSource = $buildSource; return $this; }

    public function getBuildScript(): ?string { return $this->buildScript; }
    public function setBuildScript(?string $buildScript): static { $this->buildScript = $buildScript; return $this; }

    public function getDownloads(): int { return $this->downloads; }
    public function setDownloads(int $downloads): static { $this->downloads = $downloads; return $this; }
    public function incrementDownloads(): static { $this->downloads++; return $this; }

    public function getInstalls(): int { return $this->installs; }
    public function setInstalls(int $installs): static { $this->installs = $installs; return $this; }
    public function incrementInstalls(): static { $this->installs++; return $this; }

    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(DateTimeImmutable $createdAt): static { $this->createdAt = $createdAt; return $this; }
}