<?php

declare(strict_types=1);

namespace Ardesia\Session;

use Ardesia\Support\Clock;

/** Lasts as long as the process, for tests. */
final class MemoryStore implements SessionStore
{
    /** @var array<string, array{expires: int, data: array<string, mixed>}> */
    private array $sessions = [];

    public function read(string $id): ?array
    {
        $session = $this->sessions[$id] ?? null;

        return $session !== null && $session['expires'] >= Clock::timestamp() ? $session['data'] : null;
    }

    public function write(string $id, array $data, int $seconds): void
    {
        $this->sessions[$id] = ['expires' => Clock::timestamp() + $seconds, 'data' => $data];
    }

    public function delete(string $id): void
    {
        unset($this->sessions[$id]);
    }
}
