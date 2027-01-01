<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\Output;
use Ardesia\Queue\FailedJobs;

#[Command('queue:forget', 'Delete the jobs that failed')]
final readonly class QueueForget
{
    public function __invoke(FailedJobs $failed, Output $output): void
    {
        $output->success($failed->forget().' failed jobs deleted.');
    }
}
