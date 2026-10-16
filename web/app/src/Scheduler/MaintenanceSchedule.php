<?php

/**
 * GUI-Generic Builder
 * MaintenanceSchedule.php — harmonogram zadań z ustawień schedule.* (strefa Europe/Warsaw)
 *
 * Harmonogram budowany jest przy starcie workera. Po zmianie ustawień panel zatrzymuje workery
 * (messenger:stop-workers), a Docker uruchamia je ponownie z nowymi czasami.
 *
 * @author Goral64
 */

namespace App\Scheduler;

use App\Settings\SettingsProvider;
use DateTimeZone;
use Psr\Log\LoggerInterface;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

#[AsSchedule('default')]
final class MaintenanceSchedule implements ScheduleProviderInterface
{
    public const TIMEZONE = 'Europe/Warsaw';

    private ?Schedule $schedule = null;

    public function __construct(
        private readonly SettingsProvider $settings,
        private readonly TaskRegistry $registry,
        private readonly LoggerInterface $logger,
    ) {}

    public function getSchedule(): Schedule
    {
        if ($this->schedule !== null) {
            return $this->schedule;
        }

        $schedule = (new Schedule())->add(RecurringMessage::every('1 minute', new SchedulerTick()));
        foreach ($this->registry->tasks() as $task) {
            $cron = $this->settings->get($this->registry->settingKey($task));
            if ($cron === '') {
                continue;
            }
            try {
                $schedule->add(RecurringMessage::cron($cron, new RunScheduledTask($task), new DateTimeZone(self::TIMEZONE)));
            } catch (\Throwable $e) {
                // Błędne wyrażenie nie może zatrzymać całego harmonogramu
                $this->logger->error('Harmonogram: pominięto zadanie {task} ({cron}): {message}', ['task' => $task, 'cron' => $cron, 'message' => $e->getMessage()]);
            }
        }

        return $this->schedule = $schedule;
    }
}
