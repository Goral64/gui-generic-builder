<?php

declare(strict_types=1);

namespace Tests\Unit\Sources;

use App\Sources\SourceTarget;
use PHPUnit\Framework\TestCase;

final class SourceTargetTest extends TestCase
{
    public function testDisabledWithoutRepositoryOrBranch(): void
    {
        self::assertFalse((new SourceTarget('gg-test', 'lib-test', null, 'develop'))->isEnabled());
        self::assertFalse((new SourceTarget('gg-test', 'lib-test', '', 'develop'))->isEnabled());
        self::assertFalse((new SourceTarget('gg-test', 'lib-test', 'https://github.com/a/b', ''))->isEnabled());
        self::assertTrue((new SourceTarget('gg', 'lib', 'https://github.com/a/b', 'master'))->isEnabled());
    }

    public function testCloneUrlWithoutToken(): void
    {
        $target = new SourceTarget('gg', 'lib', 'https://github.com/krycha88/GUI-Generic', 'master');

        self::assertSame('https://github.com/krycha88/GUI-Generic', $target->cloneUrl());
    }

    public function testCloneUrlWithToken(): void
    {
        $target = new SourceTarget('gg', 'lib', 'https://github.com/krycha88/GUI-Generic-NX.git', 'main', 'ghp_sekret');

        self::assertSame('https://ghp_sekret@github.com/krycha88/GUI-Generic-NX.git', $target->cloneUrl());
    }
}
