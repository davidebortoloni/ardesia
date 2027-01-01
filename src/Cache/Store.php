<?php

declare(strict_types=1);

namespace Ardesia\Cache;

/** Where cached values are kept. Values arrive already turned into text. */
interface Store
{
    public function get(string $key): ?string;

    /** @param int|null $seconds null keeps the value until it is deleted */
    public function put(string $key, string $value, ?int $seconds): void;

    /** Write only if there is no value: of many at the same time, one succeeds. */
    public function add(string $key, string $value, ?int $seconds): bool;

    /** Add to a number in one step. The time to live counts from the first call. */
    public function increment(string $key, int $by, ?int $seconds): int;

    /** Delete only if the value is still this one. */
    public function forgetIf(string $key, string $value): bool;

    public function forget(string $key): void;

    public function flush(): void;
}
