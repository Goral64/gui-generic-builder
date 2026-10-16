<?php

declare(strict_types=1);

namespace Tests\Unit\Backup;

use App\Backup\DatabaseBackup;
use PHPUnit\Framework\TestCase;

final class DatabaseBackupTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ggb-backup-test-' . uniqid();
        mkdir($this->dir . '/2026-08-01', 0o750, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*/*') ?: [] as $file) {
            unlink($file);
        }
        foreach (glob($this->dir . '/*') ?: [] as $subdir) {
            rmdir($subdir);
        }
        rmdir($this->dir);
    }

    public function testUsuwaWlasneKopieStarszeNizLimit(): void
    {
        $stare = $this->plik('ggb-20260801-0130.sql.gz', 50);
        $this->plik('ggb-20260801-0130.env.tgz', 50);
        $swieze = $this->plik('ggb-20260919-0130.sql.gz', 1);

        $usuniete = (new DatabaseBackup('ggb', $this->dir))->rotate(14);

        self::assertSame(['ggb-20260801-0130.env.tgz', 'ggb-20260801-0130.sql.gz'], $usuniete);
        self::assertFileDoesNotExist($stare);
        self::assertFileExists($swieze);
    }

    public function testNieRuszaKopiiRecznychAniDrugiegoProjektu(): void
    {
        $reczna = $this->plik('moja-kopia-przed-migracja.sql.gz', 90);
        $stary = $this->plik('wsl-ggb_db-all.sql.gz', 90);
        $drugiProjekt = $this->plik('ggb_new-20260801-0130.sql.gz', 90);

        $usuniete = (new DatabaseBackup('ggb', $this->dir))->rotate(14);

        self::assertSame([], $usuniete);
        self::assertFileExists($reczna);
        self::assertFileExists($stary);
        self::assertFileExists($drugiProjekt);
    }

    public function testKopiaProjektuGgbNieUsuwaKopiiGgbNewIOdwrotnie(): void
    {
        $this->plik('ggb-20260801-0130.sql.gz', 90);
        $nowa = $this->plik('ggb_new-20260801-0130.sql.gz', 90);

        self::assertSame(['ggb-20260801-0130.sql.gz'], (new DatabaseBackup('ggb', $this->dir))->rotate(14));
        self::assertFileExists($nowa);
        self::assertSame(['ggb_new-20260801-0130.sql.gz'], (new DatabaseBackup('ggb_new', $this->dir))->rotate(14));
    }

    public function testBrakPrefiksuKontenerowKonczySieBledem(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('DOCKER_PREFIX');

        (new DatabaseBackup(null, $this->dir))->rotate(14);
    }

    /** Tworzy plik o zadanym wieku w dniach i zwraca jego ścieżkę */
    private function plik(string $name, int $ageDays): string
    {
        $path = $this->dir . '/2026-08-01/' . $name;
        file_put_contents($path, 'test');
        touch($path, time() - $ageDays * 86400);

        return $path;
    }
}
