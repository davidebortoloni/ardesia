<?php

declare(strict_types=1);

namespace Ardesia\Queue;

/** Where the jobs wait. */
interface QueueStore
{
    public function push(string $queue, string $payload, int $delay = 0): void;

    /**
     * Take the next job, and hide it from the other workers for some seconds.
     * If this worker dies, the job comes back by itself.
     *
     * @param list<string> $queues the first ones go first
     */
    public function reserve(array $queues, int $seconds): ?ReservedJob;

    /** Hide the job for this long, counting from now. */
    public function extend(ReservedJob $job, int $seconds): void;

    public function release(ReservedJob $job, int $delay): void;

    public function delete(ReservedJob $job): void;

    public function size(string $queue = 'default'): int;
}
