<?php

declare(strict_types=1);

namespace Ardesia\Database;

use SensitiveParameter;

final readonly class ConnectionConfig
{
    /** @param array<int, mixed> $options extra PDO options */
    public function __construct(
        public Driver $driver,
        /** The database name, or the file for SQLite. */
        public string $database,
        public string $host = '127.0.0.1',
        public ?int $port = null,
        public string $username = '',
        #[SensitiveParameter]
        public string $password = '',
        public array $options = [],
    ) {
    }

    public function dsn(): string
    {
        $port = $this->port ?? $this->driver->defaultPort();

        return match ($this->driver) {
            Driver::MySql => "mysql:host={$this->host};port={$port};dbname={$this->database};charset=utf8mb4",
            Driver::Postgres => "pgsql:host={$this->host};port={$port};dbname={$this->database}",
            Driver::Sqlite => "sqlite:{$this->database}",
        };
    }
}
