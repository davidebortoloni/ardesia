<?php

declare(strict_types=1);

namespace Ardesia\Database;

use Ardesia\Container\Resettable;
use Ardesia\Database\Query\Builder;
use Closure;

/**
 * The entry point: the default connection, and the others by name.
 */
final class Database implements Resettable
{
    /** @var array<string, Connection> */
    private array $connections = [];

    public function __construct(private readonly DatabaseConfig $config)
    {
    }

    public function connection(?string $name = null): Connection
    {
        $name ??= $this->config->default;

        return $this->connections[$name] ??= new Connection($this->config->connection($name));
    }

    /** @return Builder<array<string, mixed>> */
    public function table(string $table): Builder
    {
        return $this->connection()->table($table);
    }

    /**
     * @template T
     *
     * @param Closure(Connection): T $callback
     *
     * @return T
     */
    public function transaction(Closure $callback, int $attempts = 1): mixed
    {
        return $this->connection()->transaction($callback, $attempts);
    }

    public function reset(): void
    {
        foreach ($this->connections as $connection) {
            $connection->reset();
        }
    }
}
