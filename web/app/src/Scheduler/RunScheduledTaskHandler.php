<?php

/**
 * GUI-Generic Builder
 * RunScheduledTaskHandler.php — wykonanie zadania z harmonogramu
 * @author Goral64
 */

namespace App\Scheduler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class RunScheduledTaskHandler
{
    public function __construct(
        private readonly TaskRunner $runner,
    ) {}

    public function __invoke(RunScheduledTask $message): void
    {
        $this->runner->run($message->task);
    }
}
