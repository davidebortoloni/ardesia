<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\Output;
use Ardesia\Schedule\Scheduler;
use Ardesia\Support\Clock;

#[Command('schedule:work', 'Keep running the scheduled tasks, without cron')]
final readonly class ScheduleWork
{
    public function __invoke(Scheduler $scheduler, Output $output): never
    {
        $output->line('Running the scheduled tasks. Press Ctrl+C to stop.');

        while (true) {
            sleep(60 - Clock::timestamp() % 60);
            $scheduler->run(Clock::now(), $output);
        }
    }
}
