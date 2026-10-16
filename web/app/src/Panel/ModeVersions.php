<?php

/**
 * GUI-Generic Builder
 * ModeVersions.php — wersje źródeł dla panelu: wiersz na tryb (GUI-Generic, builder.json) i wersje buildera
 * @author Goral64
 */

namespace App\Panel;

use App\Repository\SourceVersionRepository;
use App\Sources\SourceMode;
use App\State\SourceVersionStore;
use DateTimeImmutable;

use function max;

final class ModeVersions
{
    /** Format daty sprawdzenia w tabeli panelu */
    private const DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private readonly SourceVersionRepository $sourceVersions,
        private readonly SourceVersionStore $store,
    ) {}

    /**
     * Wiersze tabeli „Wersje” (tryb bez wpisów ma null w kolumnach) oraz wersje wspólne dla wszystkich trybów.
     *
     * @return array{
     *     modes: list<array{label: string, url: string, gui: ?string, json: ?string, checkedAt: ?string}>,
     *     builder: ?string,
     *     build: ?string,
     * }
     */
    public function overview(): array
    {
        $versions = $this->versions();

        $modes = [];
        foreach (SourceMode::cases() as $mode) {
            $gui = $versions[$mode->guiVersionKey()] ?? null;
            $json = $versions[$mode->jsonVersionKey()] ?? null;
            // Sprawdzono — późniejsze z potwierdzeń obu wpisów trybu (dawne pliki nie mają daty)
            $checkedAt = $gui['checkedAt'] ?? null;
            if (isset($json['checkedAt'])) {
                $checkedAt = $checkedAt === null ? $json['checkedAt'] : max($checkedAt, $json['checkedAt']);
            }
            $modes[] = [
                'label' => $mode->label(),
                'url' => $mode->urlPrefix() . '/',
                'gui' => $gui['version'] ?? null,
                'json' => $json['version'] ?? null,
                'checkedAt' => $checkedAt?->format(self::DATE_FORMAT),
            ];
        }

        return [
            'modes' => $modes,
            'builder' => $versions[SourceVersionStore::BUILDER]['version'] ?? null,
            'build' => $versions[SourceVersionStore::BUILDER_BUILD]['version'] ?? null,
        ];
    }

    /**
     * Bieżące wersje źródeł (baza, a gdy pusta — dawne pliki katalogu danych, bez daty sprawdzenia).
     *
     * @return array<string, array{version: string, checkedAt: ?DateTimeImmutable}>
     */
    private function versions(): array
    {
        // Źródłem są wersje w bazie (zapisuje je Config\Version); dawne pliki — tylko gdy baza jest pusta
        $versions = $this->sourceVersions->details();
        if ($versions !== []) {
            return $versions;
        }

        foreach (SourceVersionStore::INSTANCES as $instance) {
            $version = $this->store->fromFile($instance);
            if ($version !== null) {
                $versions[$instance] = ['version' => $version, 'checkedAt' => null];
            }
        }

        return $versions;
    }
}
