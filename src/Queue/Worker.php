<?php

declare(strict_types=1);

namespace Ardesia\Queue;

use Ardesia\Cache\Cache;
use Ardesia\Container\Container;
use Ardesia\Foundation\ExceptionHandler;
use Ardesia\Support\Clock;
use Closure;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Takes jobs from the queue and runs them, each one in a scope of its own.
 */
final class Worker
{
    public const string RESTART = 'ardesia.queue.restart';

    /** Seconds a job is hidden beyond its own time, before another worker may take it. */
    private const int MARGIN = 30;

    private bool $shouldStop = false;

    public function __construct(private readonly Container $container, private readonly ExceptionHandler $exceptions)
    {
    }

    /**
     * Work until told to stop.
     *
     * @param list<string> $queues the first ones go first
     * @param (Closure(ReservedJob, Throwable|null, float): void)|null $report called after each job
     */
    public function work(array $queues = ['default'], bool $stopWhenEmpty = false, ?int $maxJobs = null, int $sleep = 1, ?Closure $report = null): int
    {
        $this->listenForSignals();
        $started = $this->restartedAt();
        $done = 0;

        while (! $this->shouldStop && ($maxJobs === null || $done < $maxJobs) && $this->restartedAt() === $started) {
            if ($this->workOnce($queues, $report)) {
                $done++;
            } elseif ($stopWhenEmpty) {
                break;
            } else {
                sleep($sleep);
            }
        }

        return $done;
    }

    /**
     * @param list<string> $queues
     * @param (Closure(ReservedJob, Throwable|null, float): void)|null $report
     */
    public function workOnce(array $queues = ['default'], ?Closure $report = null): bool
    {
        $store = $this->container->make(QueueStore::class);
        $reserved = $store->reserve($queues, new Queued()->timeout + self::MARGIN);

        if ($reserved === null) {
            return false;
        }

        $start = hrtime(true);
        $failure = null;
        $options = new Queued();

        try {
            $job = Payload::decode($reserved->payload);
            $options = Queue::optionsOf($job);
            $options->timeout === new Queued()->timeout || $store->extend($reserved, $options->timeout + self::MARGIN);

            // A job that kills its worker never gets to fail by itself.
            if ($reserved->attempt > $options->tries) {
                throw new RuntimeException('The job started '.($reserved->attempt - 1).' times and never finished.');
            }

            $this->withTimeout($options->timeout, $job::class, fn () => $this->handle($job));
            $this->container->reset();
            $store->delete($reserved);
        } catch (MissingModel) {
            $store->delete($reserved);
        } catch (Throwable $exception) {
            $this->container->reset();
            $failure = $exception;
            $this->failed($store, $reserved, $options, $exception);
        }

        $report === null || $report($reserved, $failure, (hrtime(true) - $start) / 1e6);

        return true;
    }

    /** Run a job now, in a scope of its own. */
    public function handle(Job $job): void
    {
        $handle = [$job, 'handle'];

        if (! is_callable($handle)) {
            throw new LogicException('The job ['.$job::class.'] needs a handle() method.');
        }

        $this->container->scope()->call($handle);
    }

    private function failed(QueueStore $store, ReservedJob $job, Queued $options, Throwable $exception): void
    {
        $this->exceptions->report($exception);

        if ($job->attempt < $options->tries) {
            $store->release($job, $options->waitAfter($job->attempt));

            return;
        }

        $this->container->make(FailedJobs::class)->add($job, $exception);
        $store->delete($job);
    }

    /** @param Closure(): void $callback */
    private function withTimeout(int $seconds, string $job, Closure $callback): void
    {
        if (! function_exists('pcntl_alarm')) {
            $callback();

            return;
        }

        pcntl_async_signals(true);
        pcntl_signal(SIGALRM, static fn () => throw new JobTimedOut("{$job} did not finish in {$seconds} seconds."));
        pcntl_alarm($seconds);

        try {
            $callback();
        } finally {
            pcntl_alarm(0);
        }
    }

    /** Stop after the current job, never in the middle of it. */
    private function listenForSignals(): void
    {
        if (function_exists('pcntl_signal')) {
            pcntl_async_signals(true);

            foreach ([SIGTERM, SIGINT, SIGQUIT] as $signal) {
                pcntl_signal($signal, function (): void {
                    $this->shouldStop = true;
                });
            }
        }
    }

    private function restartedAt(): mixed
    {
        return $this->container->make(Cache::class)->get(self::RESTART);
    }

    /** Ask every worker to stop after its current job, so that new code is loaded. */
    public static function restart(Cache $cache): void
    {
        $cache->put(self::RESTART, Clock::now()->format('U.u'));
    }
}
