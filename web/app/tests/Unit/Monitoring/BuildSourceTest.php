<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\BuildSource;
use PHPUnit\Framework\TestCase;

final class BuildSourceTest extends TestCase
{
    public function testEtykiety(): void
    {
        self::assertSame('formularz', BuildSource::label(BuildSource::FORM));
        self::assertSame('aktualizacja z urządzenia', BuildSource::label(BuildSource::DEVICE_UPDATE));
        self::assertSame('pobranie', BuildSource::label(BuildSource::DOWNLOAD));
        self::assertSame('—', BuildSource::label(null), 'przebiegi sprzed zapisu źródła');
        self::assertSame('inne', BuildSource::label('inne'), 'nieznana wartość pokazywana bez zmian');
    }

    public function testRecznaCzyAutomatyczna(): void
    {
        self::assertFalse(BuildSource::isAutomatic(BuildSource::FORM));
        self::assertTrue(BuildSource::isAutomatic(BuildSource::DEVICE_UPDATE));
        self::assertTrue(BuildSource::isAutomatic(BuildSource::DOWNLOAD));
        self::assertFalse(BuildSource::isAutomatic(null));
    }
}
