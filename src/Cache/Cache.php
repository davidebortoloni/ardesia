<?php

declare(strict_types=1);

namespace Ardesia\Cache;

use Closure;
use JsonException;

/**
 * Keeps the results of slow work. Values are stored as JSON, so they can be
 * text, numbers, booleans, null and arrays of them, but not objects.
 */
final readonly class Cache
{
    public function __construct(private Store $store)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $text = $this->store->get($key);

        try {
            return $text === null ? $default : json_decode($text, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $default;
        }
    }

    /** @param int|null $seconds null keeps the value until it is deleted */
    public function put(string $key, mixed $value, ?int $seconds = null): void
    {
        $this->store->put($key, self::encode($value), $seconds);
    }

    /**
     * The cached value, or the result of the function, which is then cached.
     *
     * @template T
     *
     * @param Closure(): T $compute
     *
     * @return T
     */
    public function remember(string $key, ?int $seconds, Closure $compute): mixed
    {
        $text = $this->store->get($key);

        if ($text !== null) {
            /** @var T */
            return json_decode($text, true);
        }

        $value = $compute();
        $this->put($key, $value, $seconds);

        return $value;
    }

    public function has(string $key): bool
    {
        return $this->store->get($key) !== null;
    }

    /** Write only if there is no value yet. */
    public function add(string $key, mixed $value, ?int $seconds = null): bool
    {
        return $this->store->add($key, self::encode($value), $seconds);
    }

    public function increment(string $key, int $by = 1, ?int $seconds = null): int
    {
        return $this->store->increment($key, $by, $seconds);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    public function forget(string $key): void
    {
        $this->store->forget($key);
    }

    public function flush(): void
    {
        $this->store->flush();
    }

    /** A lock shared by every process that uses this cache. */
    public function lock(string $name, int $seconds): Lock
    {
        return new Lock($this->store, "lock:{$name}", $seconds);
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }
}
