<?php

declare(strict_types=1);

namespace Tests\Unit\Scheduler;

use App\Scheduler\MaintenanceSchedule;
use App\Scheduler\RunScheduledTask;
use App\Scheduler\SchedulerTick;
use App\Scheduler\TaskRegistry;
use App\Settings\SecretCipher;
use App\Settings\Section\ScheduleSettings;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsProvider;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use DateTimeImmutable;
use Psr\Log\NullLogger;
use Symfony\Component\Scheduler\Generator\MessageContext;

final class MaintenanceScheduleTest extends TestCase
{
    public function testDisabledTasksAreSkippedAndTickIsAlwaysPresent(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([
            ['name' => 'schedule.clean_bin', 'value' => '', 'encrypted' => 0],
            ['name' => 'schedule.sources_sync', 'value' => '30 3 * * *', 'encrypted' => 0],
        ]);
        $settings = new SettingsProvider($connection, new SettingsCatalog([new ScheduleSettings()]), new SecretCipher(null));

        $messages = [];
        foreach ((new MaintenanceSchedule($settings, new TaskRegistry(), new NullLogger()))->getSchedule()->getRecurringMessages() as $recurring) {
            foreach ($recurring->getProvider()->getMessages(new MessageContext('default', 'id', $recurring->getTrigger(), new DateTimeImmutable())) as $message) {
                $messages[] = $message instanceof RunScheduledTask ? $message->task : $message::class;
            }
        }

        self::assertContains(SchedulerTick::class, $messages);
        self::assertContains('sources_sync', $messages);
        self::assertContains('make_cores', $messages);
        self::assertNotContains('clean_bin', $messages);
    }
}
