<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\Output;
use Ardesia\Schedule\Scheduler;
use Ardesia\Support\Clock;

#[Command('schedule:run', 'Run the tasks due now; cron calls it every minute')]
final readonly class ScheduleRun
{
    public function __invoke(Scheduler $scheduler, Output $output): int
    {
        return $scheduler->run(Clock::now(), $output) === 0 ? 0 : 1;
    }
}
