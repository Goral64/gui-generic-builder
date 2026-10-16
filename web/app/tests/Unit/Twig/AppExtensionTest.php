<?php

declare(strict_types=1);

namespace Tests\Unit\Twig;

use App\Twig\AppExtension;
use PHPUnit\Framework\TestCase;

final class AppExtensionTest extends TestCase
{
    public function testRozmiarPliku(): void
    {
        self::assertSame('64 B', AppExtension::size(64));
        self::assertSame('7 kB', AppExtension::size(6733));
        self::assertSame('590 kB', AppExtension::size(603680));
        self::assertSame('1,0 MB', AppExtension::size(1048576));
        self::assertSame('12,8 MB', AppExtension::size(13421773));
    }
}
