<?php

declare(strict_types=1);

namespace Ardesia\Cache;

use Closure;

/**
 * Something only one process at a time may do. It ends by itself after the
 * given seconds, in case the process dies while holding it.
 */
final readonly class Lock
{
    private string $owner;

    public function __construct(private Store $store, private string $name, private int $seconds)
    {
        $this->owner = bin2hex(random_bytes(16));
    }

    public function acquire(): bool
    {
        return $this->store->add($this->name, $this->owner, $this->seconds);
    }

    /** Released only by who holds it: an expired lock may already belong to somebody else. */
    public function release(): bool
    {
        return $this->store->forgetIf($this->name, $this->owner);
    }

    /**
     * Run the function if the lock is free, waiting for it up to some seconds.
     *
     * @param Closure(): void $callback
     *
     * @return bool whether it ran
     */
    public function run(Closure $callback, float $wait = 0): bool
    {
        $end = microtime(true) + $wait;

        while (! $this->acquire()) {
            if (microtime(true) >= $end) {
                return false;
            }

            usleep(50_000);
        }

        try {
            $callback();
        } finally {
            $this->release();
        }

        return true;
    }
}
