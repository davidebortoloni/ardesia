<?php

declare(strict_types=1);

namespace Ardesia\Session;

use Ardesia\Database\Database;
use Ardesia\Database\Query\Builder;
use Ardesia\Support\Clock;

/** A table, for applications that run on more than one server. See sessions in the docs for its migration. */
final readonly class DatabaseStore implements SessionStore
{
    public function __construct(private Database $database, private string $table = 'sessions')
    {
    }

    public function read(string $id): ?array
    {
        $row = $this->query()->where('id', hash('sha256', $id))->where('expires_at', '>=', Clock::now())->first();
        $data = is_string($row['data'] ?? null) ? json_decode($row['data'], true) : null;

        /** @var array<string, mixed>|null */
        return is_array($data) ? $data : null;
    }

    public function write(string $id, array $data, int $seconds): void
    {
        $this->query()->upsert([
            'id' => hash('sha256', $id),
            'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'expires_at' => Clock::in($seconds),
        ], ['id']);

        if (random_int(1, 200) === 1) {
            $this->query()->where('expires_at', '<', Clock::now())->delete();
        }
    }

    public function delete(string $id): void
    {
        $this->query()->where('id', hash('sha256', $id))->delete();
    }

    /** @return Builder<array<string, mixed>> */
    private function query(): Builder
    {
        return $this->database->table($this->table);
    }
}
