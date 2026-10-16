<?php
/**
 * GUI-Generic Builder
 * FirmwareBuild.php — encja Doctrine zastępująca pliki metas/
 * @author Goral64
 */

namespace App\Entity;

use App\Repository\FirmwareBuildRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FirmwareBuildRepository::class)]
#[ORM\Table(name: 'firmware_builds')]
class FirmwareBuild
{
    #[ORM\Id]
    #[ORM\Column(length: 32)]
    private string $hash = '';

    // Ścieżka wskazywana przez symlink (relative do DATA_DIR), np. bv6.1/gv26.03.10/pl/abc123
    #[ORM\Column(length: 100)]
    private string $hashUrl = '';

    // wait | building | ready | error | outdated | invalid (rozmiar pamięci z innego układu — nie do skompilowania)
    #[ORM\Column(length: 20, options: ['default' => 'wait'])]
    private string $status = 'wait';

    // Licznik kompilacji (ile razy ten hash był kompilowany dla różnych wersji)
    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    private int $compilations = 0;

    // Łączna liczba pobrań pliku binarnego (suma po wszystkich wersjach)
    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    private int $downloads = 0;

    // Łączna liczba instalacji OTA (suma po wszystkich wersjach)
    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    private int $installs = 0;

    #[ORM\Column(length: 40)]
    private string $builderVer = '';

    #[ORM\Column(length: 40)]
    private string $guiVer = '';

    #[ORM\Column(length: 10)]
    private string $lang = '';

    #[ORM\Column(length: 10)]
    private string $mode = '';

    #[ORM\Column(length: 100)]
    private string $board = '';

    #[ORM\Column(length: 100)]
    private string $boardModel = '';

    #[ORM\Column(length: 150)]
    private string $boardName = '';

    #[ORM\Column(length: 20)]
    private string $boardVersion = '';

    #[ORM\Column(length: 50)]
    private string $jsonBoard = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $jsonDefinition = '';

    #[ORM\Column(length: 64)]
    private string $flashSize = '';

    #[ORM\Column(length: 20)]
    private string $fcpu = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $flags = '';

    #[ORM\Column(length: 255)]
    private string $configOption = '';

    #[ORM\Column]
    private bool $testMode = false;

    #[ORM\Column(type: Types::JSON)]
    private array $options = [];

    #[ORM\Column(type: Types::TEXT)]
    private string $serializedBuild = '';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\OneToMany(targetEntity: FirmwareBuildVersion::class, mappedBy: 'build', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $versions;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->versions  = new ArrayCollection();
    }

    public function getHash(): string { return $this->hash; }
    public function setHash(string $hash): static { $this->hash = $hash; return $this; }

    public function getHashUrl(): string { return $this->hashUrl; }
    public function setHashUrl(string $hashUrl): static { $this->hashUrl = $hashUrl; return $this; }

    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): static { $this->status = $status; return $this; }

    public function getCompilations(): int { return $this->compilations; }
    public function incrementCompilations(): static { $this->compilations++; return $this; }

    public function getDownloads(): int { return $this->downloads; }
    public function incrementDownloads(): static { $this->downloads++; return $this; }

    public function getInstalls(): int { return $this->installs; }
    public function incrementInstalls(): static { $this->installs++; return $this; }

    public function getBuilderVer(): string { return $this->builderVer; }
    public function setBuilderVer(string $builderVer): static { $this->builderVer = $builderVer; return $this; }

    public function getGuiVer(): string { return $this->guiVer; }
    public function setGuiVer(string $guiVer): static { $this->guiVer = $guiVer; return $this; }

    public function getLang(): string { return $this->lang; }
    public function setLang(string $lang): static { $this->lang = $lang; return $this; }

    public function getMode(): string { return $this->mode; }
    public function setMode(string $mode): static { $this->mode = $mode; return $this; }

    public function getBoard(): string { return $this->board; }
    public function setBoard(string $board): static { $this->board = $board; return $this; }

    public function getBoardModel(): string { return $this->boardModel; }
    public function setBoardModel(string $boardModel): static { $this->boardModel = $boardModel; return $this; }

    public function getBoardName(): string { return $this->boardName; }
    public function setBoardName(string $boardName): static { $this->boardName = $boardName; return $this; }

    public function getBoardVersion(): string { return $this->boardVersion; }
    public function setBoardVersion(string $boardVersion): static { $this->boardVersion = $boardVersion; return $this; }

    public function getJsonBoard(): string { return $this->jsonBoard; }
    public function setJsonBoard(string $jsonBoard): static { $this->jsonBoard = $jsonBoard; return $this; }

    public function getJsonDefinition(): string { return $this->jsonDefinition; }
    public function setJsonDefinition(string $jsonDefinition): static { $this->jsonDefinition = $jsonDefinition; return $this; }

    public function getFlashSize(): string { return $this->flashSize; }
    public function setFlashSize(string $flashSize): static { $this->flashSize = $flashSize; return $this; }

    public function getFcpu(): string { return $this->fcpu; }
    public function setFcpu(string $fcpu): static { $this->fcpu = $fcpu; return $this; }

    public function getFlags(): string { return $this->flags; }
    public function setFlags(string $flags): static { $this->flags = $flags; return $this; }

    public function getConfigOption(): string { return $this->configOption; }
    public function setConfigOption(string $configOption): static { $this->configOption = $configOption; return $this; }

    public function isTestMode(): bool { return $this->testMode; }
    public function setTestMode(bool $testMode): static { $this->testMode = $testMode; return $this; }

    public function getOptions(): array { return $this->options; }
    public function setOptions(array $options): static { $this->options = $options; return $this; }

    public function getSerializedBuild(): string { return $this->serializedBuild; }
    public function setSerializedBuild(string $serializedBuild): static { $this->serializedBuild = $serializedBuild; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(\DateTimeImmutable $createdAt): static { $this->createdAt = $createdAt; return $this; }

    /** @return Collection<int, FirmwareBuildVersion> */
    public function getVersions(): Collection { return $this->versions; }

    public function addVersion(FirmwareBuildVersion $version): static
    {
        if (!$this->versions->contains($version)) {
            $this->versions->add($version);
            $version->setBuild($this);
        }
        return $this;
    }
}