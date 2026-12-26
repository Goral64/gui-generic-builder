<?php

/**
 * GUI-Generic Builder
 * BuildScriptRevisionTest.php — strażnik wersji kompilacji (builder.build_version w config/builder_version.yaml)
 *
 * Kod, który składa skrypt kompilacji (flagi, płytka, układ, adres bootloadera), ma odcisk zapisany obok wersji
 * kompilacji. Zmiana tego kodu bez decyzji o wersji kompilacji zatrzymuje test: firmware skompilowane starszym kodem
 * leżałoby pod tą samą ścieżką bv…/gv… co nowe.
 *
 * @author Goral64
 */

declare(strict_types=1);

namespace Tests\Unit\Build;

use arduino_cli\Build;
use App\Builder\BuilderVersion;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class BuildScriptRevisionTest extends TestCase
{
    /** Metody Build składające skrypt kompilacji */
    private const METHODS = ['prepareOptions', 'prepareBuild', 'buildBin'];

    /** Pliki, z których skrypt bierze płytkę, układ i adres bootloadera, oraz tekst skryptów obu kompilatorów */
    private const FILES = [
        'arduino_cli/BoardCatalog.php',
        'arduino_cli/BoardDeclarations.php',
        'Firmware/ArduinoBuildScript.php',
        'Platformio/PioBuildScript.php',
        'Firmware/ShellWord.php',
    ];

    public function testZmianaSkryptuKompilacjiWymagaDecyzjiOWersjiKompilacji(): void
    {
        $fingerprint = $this->fingerprint();

        self::assertSame(
            BuilderVersion::current()->buildFingerprint,
            $fingerprint,
            "Zmienił się kod skryptu kompilacji (odcisk {$fingerprint}). W config/builder_version.yaml:\n"
            . "- zmiana może zmienić firmware → builder.build_version = builder.version i nowy builder.build_fingerprint,\n"
            . '- zmiana bez wpływu na wynik (np. refaktoryzacja) → tylko nowy builder.build_fingerprint.',
        );
    }

    public function testZamowienieZapisywaneWBaziePrzedSkryptemKolejki(): void
    {
        $method = new ReflectionMethod(Build::class, 'buildBin');
        $code = implode('', array_slice(file((string) $method->getFileName()) ?: [], (int) $method->getStartLine() - 1, (int) $method->getEndLine() - (int) $method->getStartLine() + 1));
        $save = strpos($code, '$this->store()->save(');
        $queue = strpos($code, 'file_put_contents($sh,');

        self::assertIsInt($save);
        self::assertIsInt($queue);
        self::assertLessThan($queue, $save, 'Nieudany zapis zamówienia zostawiałby w kolejce kompilację bez wiersza w bazie');
    }

    /**
     * Skrót kodu bez komentarzy i białych znaków — zmiana samych komentarzy lub formatowania go nie zmienia.
     */
    private function fingerprint(): string
    {
        $sources = [];
        $lines = file((string) (new \ReflectionClass(Build::class))->getFileName()) ?: [];
        foreach (self::METHODS as $method) {
            $reflection = new ReflectionMethod(Build::class, $method);
            $start = (int) $reflection->getStartLine();
            $sources[] = implode('', array_slice($lines, $start - 1, (int) $reflection->getEndLine() - $start + 1));
        }
        foreach (self::FILES as $file) {
            $sources[] = (string) file_get_contents(dirname(__DIR__, 3) . '/src/' . $file);
        }

        $code = '';
        foreach ($sources as $source) {
            foreach (\PhpToken::tokenize('<?php ' . $source) as $token) {
                if (!$token->is([T_COMMENT, T_DOC_COMMENT, T_WHITESPACE, T_OPEN_TAG])) {
                    $code .= $token->text . ' ';
                }
            }
        }

        return sha1($code);
    }
}
