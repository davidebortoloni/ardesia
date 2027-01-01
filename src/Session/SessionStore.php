<?php

declare(strict_types=1);

namespace Ardesia\Session;

/** Where the sessions are kept. */
interface SessionStore
{
    /** @return array<string, mixed>|null null when there is no such session, or it is too old */
    public function read(string $id): ?array;

    /** @param array<string, mixed> $data */
    public function write(string $id, array $data, int $seconds): void;

    public function delete(string $id): void;
}
