<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Cache\Cache;
use Ardesia\Console\Command;
use Ardesia\Console\Output;
use Ardesia\Queue\Worker;

#[Command('queue:restart', 'Stop the workers after their current job, to load new code')]
final readonly class QueueRestart
{
    public function __invoke(Cache $cache, Output $output): void
    {
        Worker::restart($cache);
        $output->success('The workers will stop after their current job.');
    }
}
