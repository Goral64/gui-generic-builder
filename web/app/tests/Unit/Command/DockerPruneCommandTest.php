<?php

namespace App\Tests\Unit\Command;

use App\Command\DockerPruneCommand;
use PHPUnit\Framework\TestCase;

final class DockerPruneCommandTest extends TestCase
{
    public function testReclaimedFromImagePrune(): void
    {
        $output = "Deleted Images:\ndeleted: sha256:abc\n\nTotal reclaimed space: 1.25GB\n";
        self::assertSame('1.25GB', DockerPruneCommand::reclaimed($output));
    }

    public function testReclaimedFromBuilderPrune(): void
    {
        $output = "ID\t\t\t\t\t\tRECLAIMABLE\tSIZE\t\tLAST ACCESSED\nabc123\ttrue\t\t512MB\t\t9 days ago\nTotal:\t14.98GB\n";
        self::assertSame('14.98GB', DockerPruneCommand::reclaimed($output));
    }

    public function testReclaimedMissing(): void
    {
        self::assertNull(DockerPruneCommand::reclaimed(''));
    }
}
