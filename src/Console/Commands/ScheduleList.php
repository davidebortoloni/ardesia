<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\Output;
use Ardesia\Schedule\Schedule;
use Ardesia\Support\Clock;

#[Command('schedule:list', 'Show the scheduled tasks and when they run next')]
final readonly class ScheduleList
{
    public function __invoke(Schedule $schedule, Output $output): void
    {
        $rows = [];

        foreach ($schedule->tasks as $task) {
            $rows[] = [$task->cron->expression, $task->name, $task->next(Clock::now())?->format('Y-m-d H:i T') ?? 'never'];
        }

        $rows === [] ? $output->line('Nothing is scheduled.') : $output->table(['When', 'What', 'Next'], $rows);
    }
}
