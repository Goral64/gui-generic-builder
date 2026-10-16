<?php

/**
 * GUI-Generic Builder
 * RunScheduledTask.php — komunikat harmonogramu: uruchom zadanie o danym kluczu
 * @author Goral64
 */

namespace App\Scheduler;

final readonly class RunScheduledTask
{
    public function __construct(
        public string $task,
    ) {}
}
