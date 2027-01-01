<?php

declare(strict_types=1);

namespace Ardesia\Queue;

use Ardesia\Support\Clock;

/** Lasts as long as the process, for tests. */
final class MemoryStore implements QueueStore
{
    private int $last = 0;

    /** @var array<int, array{queue: string, payload: string, attempts: int, at: int}> */
    private array $jobs = [];

    public function push(string $queue, string $payload, int $delay = 0): void
    {
        $this->jobs[++$this->last] = ['queue' => $queue, 'payload' => $payload, 'attempts' => 0, 'at' => Clock::timestamp() + $delay];
    }

    public function reserve(array $queues, int $seconds): ?ReservedJob
    {
        foreach ($queues as $queue) {
            foreach ($this->jobs as $id => $job) {
                if ($job['queue'] === $queue && $job['at'] <= Clock::timestamp()) {
                    $this->jobs[$id]['attempts']++;
                    $this->jobs[$id]['at'] = Clock::timestamp() + $seconds;

                    return new ReservedJob($id, $queue, $job['payload'], $job['attempts'] + 1);
                }
            }
        }

        return null;
    }

    public function extend(ReservedJob $job, int $seconds): void
    {
        $this->release($job, $seconds);
    }

    public function release(ReservedJob $job, int $delay): void
    {
        if (isset($this->jobs[$job->id])) {
            $this->jobs[$job->id]['at'] = Clock::timestamp() + $delay;
        }
    }

    public function delete(ReservedJob $job): void
    {
        unset($this->jobs[$job->id]);
    }

    public function size(string $queue = 'default'): int
    {
        return count(array_filter($this->jobs, static fn (array $job): bool => $job['queue'] === $queue));
    }

    /** @return list<Job> the jobs still waiting, oldest first */
    public function jobs(): array
    {
        return array_map(static fn (array $job): Job => Payload::decode($job['payload']), array_values($this->jobs));
    }
}
