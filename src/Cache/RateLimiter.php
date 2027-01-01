<?php

declare(strict_types=1);

namespace Ardesia\Cache;

use Ardesia\Support\Clock;

/** Counts attempts in fixed windows of time. */
final readonly class RateLimiter
{
    public function __construct(private Store $store)
    {
    }

    /** Count one attempt and say how many are left: below zero, it is too many. */
    public function hit(string $name, int $limit, int $seconds): int
    {
        return $limit - $this->store->increment($this->key($name, $seconds), 1, $seconds);
    }

    /** Only looks. To enforce a limit use hit(), which counts and answers in one step. */
    public function isBlocked(string $name, int $limit, int $seconds): bool
    {
        return (int) $this->store->get($this->key($name, $seconds)) >= $limit;
    }

    public function clear(string $name, int $seconds): void
    {
        $this->store->forget($this->key($name, $seconds));
    }

    /** How long until the count starts again. */
    public function secondsLeft(int $seconds): int
    {
        return $seconds - Clock::timestamp() % $seconds;
    }

    private function key(string $name, int $seconds): string
    {
        return 'limit:'.hash('sha256', $name).':'.intdiv(Clock::timestamp(), max($seconds, 1));
    }
}
