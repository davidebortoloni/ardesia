<?php

declare(strict_types=1);

namespace Ardesia\Cache;

use Ardesia\Support\Clock;

/** Lasts as long as the process, for tests and commands. */
final class MemoryStore implements Store
{
    /** @var array<string, array{value: string, expires: int|null}> */
    private array $values = [];

    public function get(string $key): ?string
    {
        $entry = $this->values[$key] ?? null;

        if ($entry === null || ($entry['expires'] !== null && $entry['expires'] <= Clock::timestamp())) {
            unset($this->values[$key]);

            return null;
        }

        return $entry['value'];
    }

    public function put(string $key, string $value, ?int $seconds): void
    {
        $this->values[$key] = ['value' => $value, 'expires' => $seconds === null ? null : Clock::timestamp() + $seconds];
    }

    public function add(string $key, string $value, ?int $seconds): bool
    {
        if ($this->get($key) !== null) {
            return false;
        }

        $this->put($key, $value, $seconds);

        return true;
    }

    public function increment(string $key, int $by, ?int $seconds): int
    {
        $this->add($key, '0', $seconds);
        $this->values[$key]['value'] = (string) ((int) $this->values[$key]['value'] + $by);

        return (int) $this->values[$key]['value'];
    }

    public function forgetIf(string $key, string $value): bool
    {
        if ($this->get($key) !== $value) {
            return false;
        }

        $this->forget($key);

        return true;
    }

    public function forget(string $key): void
    {
        unset($this->values[$key]);
    }

    public function flush(): void
    {
        $this->values = [];
    }
}
