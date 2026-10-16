<?php

/**
 * GUI-Generic Builder
 * BuilderVersionTest.php — plik wersji buildera (config/builder_version.yaml)
 * @author Goral64
 */

declare(strict_types=1);

namespace Tests\Unit\Builder;

use App\Builder\BuilderVersion;
use PHPUnit\Framework\TestCase;

final class BuilderVersionTest extends TestCase
{
    public function testWersjaBuilderaDatowa(): void
    {
        // RR.MM.DD, kolejny etap tego samego dnia .1, .2 …
        self::assertMatchesRegularExpression('/^\d{2}\.\d{2}\.\d{2}(\.\d+)?$/', BuilderVersion::current()->version);
    }

    public function testWersjaKompilacjiBezZnakowPsujacychSciezke(): void
    {
        // Segment bv ścieżki firmware i nazwy pliku zadania — bez /, _ i spacji
        self::assertMatchesRegularExpression('/^[0-9A-Za-z.+]+$/', BuilderVersion::current()->buildVersion);
    }

    public function testBrakWartosciWPliku(): void
    {
        $file = sys_get_temp_dir() . '/ggb-wersja-' . uniqid() . '.yaml';
        file_put_contents($file, "parameters:\n    builder.version: '26.09.24'\n");
        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('builder.build_version');
            BuilderVersion::fromFile($file);
        } finally {
            unlink($file);
        }
    }
}
