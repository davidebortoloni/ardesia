<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\Option;
use Ardesia\Console\Output;
use Ardesia\Queue\ReservedJob;
use Ardesia\Queue\Worker;
use Throwable;

#[Command('queue:work', 'Run the jobs of the queue')]
final readonly class QueueWork
{
    public function __invoke(
        Worker $worker,
        Output $output,
        #[Option('Queues to work on, with commas; the first ones go first')] string $queue = 'default',
        #[Option('Stop when there is nothing left to do')] bool $stopWhenEmpty = false,
        #[Option('Stop after this many jobs')] ?int $max = null,
        #[Option('Seconds to wait when there is nothing to do')] int $sleep = 1,
    ): void {
        $output->line('Waiting for jobs. Press Ctrl+C to stop.');
        $worker->work(explode(',', $queue), $stopWhenEmpty, $max, $sleep, static function (ReservedJob $job, ?Throwable $failure, float $time) use ($output): void {
            preg_match('/"job":"([^"]+)"/', $job->payload, $match);
            $name = str_replace('\\\\', '\\', $match[1] ?? 'unknown');
            $failure === null
                ? $output->success(sprintf('%s (%d ms)', $name, $time))
                : $output->error("{$name}, attempt {$job->attempt}: {$failure->getMessage()}");
        });
    }
}
