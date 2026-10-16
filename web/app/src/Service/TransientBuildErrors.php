<?php

/**
 * GUI-Generic Builder
 * TransientBuildErrors.php — błędy kompilacji wynikające z infrastruktury, nie z kodu
 *
 * Taka wersja nie jest zapisywana jako błąd na stałe: wpis i katalog wersji są usuwane, więc następne zamówienie
 * albo zapytanie urządzenia skompiluje ją od nowa (zapisany błąd byłby wydawany aż do nowej wersji GUI).
 *
 * @author Goral64
 */

namespace App\Service;

use App\Entity\FirmwareBuildVersion;
use App\Repository\FirmwareBuildVersionRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

use function preg_match;
use function str_contains;

final class TransientBuildErrors
{
    /**
     * Fragment wspólny dla wyszukiwania w bazie i wzorzec dokładny: katalog kompilacji zniknął w trakcie pracy
     * (np. druga kompilacja tego samego szkicu z --clean) — wszystkie procesy gcc padają naraz.
     */
    public const FRAGMENT = 'opening dependency file';

    private const PATTERN = '/fatal error: opening dependency file \S+: No such file or directory/';

    public function __construct(
        private readonly FirmwareBuildVersionRepository $versions,
        #[Autowire('%env(DATA_DIR)%')]
        private readonly string $dataDir,
    ) {}

    public static function isTransient(?string $errorLog): bool
    {
        return $errorLog !== null && str_contains($errorLog, self::FRAGMENT) && preg_match(self::PATTERN, $errorLog) === 1;
    }

    /**
     * Usuwa wersję: katalog w danych aplikacji i wpis w bazie.
     */
    public function discard(FirmwareBuildVersion $version): void
    {
        $path = $version->getPath();
        if ($path !== '' && !str_contains($path, '..')) {
            (new Filesystem())->remove($this->dataDir . '/' . $path);
        }
        $this->versions->remove($version);
    }
}
