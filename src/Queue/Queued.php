<?php

declare(strict_types=1);

namespace Ardesia\Queue;

use Attribute;

/**
 * How a job runs. On a listener, it also means that the listener is a job.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Queued
{
    /** @param list<int> $backoff seconds to wait before each new attempt; the last one repeats */
    public function __construct(
        public string $queue = 'default',
        public int $tries = 3,
        public array $backoff = [10, 60, 300],
        /** Seconds after which the job is stopped. */
        public int $timeout = 60,
    ) {
    }

    public function waitAfter(int $attempt): int
    {
        return $this->backoff === [] ? 0 : $this->backoff[min($attempt, count($this->backoff)) - 1];
    }
}
