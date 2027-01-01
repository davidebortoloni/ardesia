<?php

declare(strict_types=1);

namespace Ardesia\Schedule;

use Ardesia\Cache\Cache;
use Ardesia\Console\ConsoleException;
use Ardesia\Console\Kernel;
use Ardesia\Console\Output;
use Ardesia\Container\Container;
use Ardesia\Foundation\ExceptionHandler;
use Ardesia\Queue\Job;
use Ardesia\Queue\Queue;
use DateTimeImmutable;
use Throwable;

/**
 * Runs what is due. The servers that share a cache also share the work: each
 * task runs once a minute, on the server that gets there first.
 */
final readonly class Scheduler
{
    public function __construct(
        private Schedule $schedule,
        private Cache $cache,
        private Container $container,
        private ExceptionHandler $exceptions,
    ) {
    }

    /** @return int how many tasks failed */
    public function run(DateTimeImmutable $now, Output $output): int
    {
        $failed = 0;

        foreach ($this->schedule->tasks as $task) {
            if (! $task->isDue($now) || ! $this->cache->add("schedule:{$task->name}:{$task->cron->expression}:{$now->format('YmdHi')}", true, 3600)) {
                continue;
            }

            try {
                $this->start($task, $output);
            } catch (Throwable $exception) {
                $failed++;
                $this->exceptions->report($exception);
                $output->error("{$task->name}: {$exception->getMessage()}");
            }
        }

        return $failed;
    }

    private function start(Task $task, Output $output): void
    {
        $start = hrtime(true);
        $work = fn () => $this->perform($task, $output);

        if ($task->overlap === null) {
            $work();
        } elseif (! $this->cache->lock("schedule:{$task->name}", $task->overlap * 60)->run($work)) {
            $output->warning("{$task->name} is still running since the last time: skipped.");

            return;
        }

        $output->success(sprintf('%s (%d ms)', $task->name, (hrtime(true) - $start) / 1e6));
    }

    private function perform(Task $task, Output $output): void
    {
        $scope = $this->container->scope();

        if (is_string($task->work)) {
            $arguments = array_values(array_filter(str_getcsv($task->work, ' ', '"', ''), is_string(...)));

            if ($scope->make(Kernel::class)->run($arguments, $output) !== 0) {
                throw new ConsoleException('The command failed.');
            }
        } elseif ($task->work instanceof Job) {
            $scope->make(Queue::class)->push($task->work);
        } else {
            $scope->call($task->work);
        }
    }
}
