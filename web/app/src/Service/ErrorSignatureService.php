<?php
/**
 * GUI-Generic Builder
 * ErrorSignatureService.php — normalizuje treść error.log do sygnatury MD5
 * Sygnatura jest niezależna od hasha kompilacji, dzięki czemu ten sam błąd
 * w wielu kompilacjach daje identyczną sygnaturę.
 * @author Goral64
 */

namespace App\Service;

use App\Firmware\PartitionTable;

use function array_filter;
use function array_unique;
use function array_values;
use function implode;
use function md5;
use function preg_match;
use function preg_replace;
use function explode;
use function str_starts_with;
use function strpos;
use function substr;
use function mb_strcut;
use function sort;
use function trim;

class ErrorSignatureService
{
    // Kolumna error_excerpt powiadomienia jest typu TEXT (64 KB)
    private const EXCERPT_MAX_BYTES = 65535;

    private const PLATFORMIO_PROGRESS = '/^(?:(?:Compiling|Archiving|Linking|Indexing|Building|Retrieving|Checking size|Unpacking'
        . '|Downloading|Tool Manager:|Library Manager:|Platform Manager:|Settings pages:|\[ComponentManager\]) |\|[- ]|=+ |ggb +(?:FAILED|SUCCESS)|Environment +Status)/';

    /**
     * Oblicza sygnaturę MD5 znormalizowanego logu błędu.
     * Usuwa nagłówki specyficzne dla danego hasha (OUTPUT, BOARD, OPTIONS itp.)
     * oraz ścieżki build-specific — tak żeby ten sam błąd kompilatora
     * w różnych hashach i z różnymi opcjami dawał identyczną sygnaturę.
     */
    public function computeSignature(string $errorLogContent): string
    {
        $normalized = $this->normalize($errorLogContent);
        return md5($normalized);
    }

    /**
     * Log do treści emaila — cały (logi mają kilka kilobajtów, a pierwsze 3000 znaków często kończyły się przed
     * właściwymi błędami kompilatora). Limit tylko dla kolumny TEXT powiadomienia, bez przecinania znaku UTF-8.
     */
    public function excerpt(string $errorLogContent): string
    {
        return mb_strcut(trim($errorLogContent), 0, self::EXCERPT_MAX_BYTES, 'UTF-8');
    }

    private function normalize(string $content): string
    {
        // Obraz za duży na partycję aplikacji — log zależy od zestawu opcji (rozmiary sekcji), a przyczyna jest jedna
        if (PartitionTable::imageTooLarge($content) !== null) {
            return PartitionTable::IMAGE_TOO_LARGE;
        }
        // PlatformIO: przed wyjściem kompilacji log ma sekcję [env:ggb] z flagami i hashem zamówienia (wypisuje ją
        // ggb_env.py) — kompilacja zaczyna się od „Processing ggb”
        $processing = strpos($content, "\nProcessing ggb ");
        $platformio = str_starts_with($content, '[env:ggb]') && $processing !== false;
        if ($platformio) {
            $content = substr($content, $processing + 1);
        }
        $lines = explode("\n", $content);

        // Usuń linie nagłówkowe specyficzne dla danego hasha/buildu
        $skipPrefixes = ['OUTPUT ', 'BOARD ', 'BOARD_NAME', 'TEMPLATE_JSON', 'JSON_DEFINITION', 'OPTIONS '];
        $lines = array_values(array_filter($lines, static function (string $line) use ($skipPrefixes): bool {
            foreach ($skipPrefixes as $prefix) {
                if (str_starts_with(trim($line), $prefix)) {
                    return false;
                }
            }
            // Pomiń puste linie informacyjne (np. "Multiple libraries were found...")
            if (preg_match('/^(Multiple libraries were found|Used:|Not used:)/', trim($line))) {
                return false;
            }
            // PlatformIO: postęp kompilacji (zbiór plików zależy od opcji), drzewo zależności, pobieranie pakietów,
            // podsumowanie z czasem
            if (preg_match(self::PLATFORMIO_PROGRESS, $line)) {
                return false;
            }
            return true;
        }));

        $content = implode("\n", $lines);

        // Usuń nazwę katalogu i pliku buildu: GUI-Generic_[tryb_]bv..._gv..._lang_{hash32}[/ lub .ino] —
        // od włączenia komunikatów kompilatora do error.log występuje też w nazwie pliku (…_{hash32}.ino:123:4);
        // pio_ — katalog kopii źródeł kompilacji PlatformIO
        $content = preg_replace(
            '#(?:GUI-Generic|pio)_(?:test_|fork_|fork-test_)?bv[^/\s]+_gv[^/\s]+_[a-z]{2,5}_[0-9a-f]{32}#',
            '{BUILD}',
            $content
        );

        // Usuń ścieżki /app_data/bv.../gv.../lang/{hash32}
        $content = preg_replace(
            '#/app_data/(?:test/|fork/|fork-test/)?bv[^/\s]+/gv[^/\s]+/[a-z]{2,5}/[0-9a-f]{32}#',
            '{DATA_PATH}',
            $content
        );

        // Usuń samodzielne 32-znakowe hashe hex (na wszelki wypadek)
        $content = preg_replace('/\b[0-9a-f]{32}\b/', '{HASH}', $content);

        // PlatformIO kompiluje pliki równolegle — bloki błędów przychodzą w różnej kolejności; ten sam błąd to ten sam
        // zbiór linii
        if ($platformio) {
            $lines = array_unique(explode("\n", (string) $content));
            sort($lines);
            $content = implode("\n", $lines);
        }

        return trim((string) $content);
    }
}
