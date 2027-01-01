<?php

declare(strict_types=1);

namespace Ardesia\Database;

use Ardesia\Config\Env;
use LogicException;

final readonly class DatabaseConfig
{
    /** @param array<string, ConnectionConfig> $connections */
    public function __construct(public array $connections, public string $default = 'default')
    {
    }

    /**
     * One connection, described by the DB_* variables.
     *
     * @param string $folder where the path of a SQLite file starts from
     */
    public static function fromEnv(Env $env, string $folder = ''): self
    {
        $driver = $env->enum('DB_DRIVER', Driver::Sqlite);
        $database = $env->string('DB_DATABASE', $driver->defaultDatabase());

        if ($folder !== '' && $driver->defaultDatabase() === ':memory:' && preg_match('#^(?::memory:$|file:|/|[A-Za-z]:)#', $database) !== 1) {
            $database = "{$folder}/{$database}";
        }

        return new self(['default' => new ConnectionConfig(
            driver: $driver,
            database: $database,
            host: $env->string('DB_HOST', '127.0.0.1'),
            port: $env->int('DB_PORT', $driver->defaultPort()),
            username: $env->string('DB_USERNAME', ''),
            password: $env->string('DB_PASSWORD', ''),
        )]);
    }

    public function connection(string $name): ConnectionConfig
    {
        return $this->connections[$name] ?? throw new LogicException("The database connection [{$name}] is not configured.");
    }
}
