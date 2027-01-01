<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Argument;
use Ardesia\Console\Command;
use Ardesia\Console\Output;
use Ardesia\Queue\FailedJobs;

#[Command('queue:retry', 'Put failed jobs back in their queue')]
final readonly class QueueRetry
{
    public function __invoke(FailedJobs $failed, Output $output, #[Argument('The ids of the jobs; all of them if there are none')] int ...$ids): void
    {
        $output->success($failed->retry(array_values($ids)).' jobs are back in the queue.');
    }
}
