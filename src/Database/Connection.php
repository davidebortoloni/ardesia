<?php

declare(strict_types=1);

namespace Ardesia\Database;

use Ardesia\Database\Grammar\Grammar;
use Ardesia\Database\Query\Builder;
use Ardesia\Support\Clock;
use BackedEnum;
use Closure;
use DateTimeInterface;
use Generator;
use LogicException;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * One database connection, opened on first use and kept by the worker.
 * Prepared statements are kept too, so a repeated query is parsed only once.
 */
final class Connection
{
    private const int MAX_STATEMENTS = 200;

    public readonly Grammar $grammar;

    private ?PDO $pdo = null;

    /** @var array<string, PDOStatement> */
    private array $statements = [];

    private int $transactions = 0;

    private bool $isTesting = false;

    /** @var list<Closure(): void> */
    private array $afterCommit = [];

    /** @var list<Closure(string, list<mixed>, float): void> */
    private array $listeners = [];

    public function __construct(private readonly ConnectionConfig $config)
    {
        $this->grammar = $config->driver->grammar();
    }

    public function driver(): Driver
    {
        return $this->config->driver;
    }

    /** @return Builder<array<string, mixed>> */
    public function table(string $table): Builder
    {
        /** @var Builder<array<string, mixed>> $builder */
        $builder = new Builder($this);

        return $builder->from($table);
    }

    /**
     * @param list<mixed> $bindings
     *
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $bindings = []): array
    {
        /** @var list<array<string, mixed>> */
        return $this->execute($sql, $bindings)->fetchAll();
    }

    /**
     * One row at a time, for results too large to hold in memory.
     *
     * @param list<mixed> $bindings
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function cursor(string $sql, array $bindings = []): Generator
    {
        $statement = $this->execute($sql, $bindings, false);

        while (is_array($row = $statement->fetch())) {
            /** @var array<string, mixed> $row */
            yield $row;
        }
    }

    /**
     * @param list<mixed> $bindings
     *
     * @return int how many rows changed
     */
    public function affect(string $sql, array $bindings = []): int
    {
        return $this->execute($sql, $bindings)->rowCount();
    }

    /** Run SQL that is not worth preparing, such as the definition of a table. */
    public function unprepared(string $sql): void
    {
        $this->measured($sql, [], fn (): int|false => $this->pdo()->exec($sql));
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * Commits when the function returns, rolls back when it throws. Nested
     * calls use savepoints. A deadlock is retried up to the given attempts.
     *
     * @template T
     *
     * @param Closure(self): T $callback
     *
     * @return T
     */
    public function transaction(Closure $callback, int $attempts = 1): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            $this->begin();

            try {
                $result = $callback($this);
                $this->commit();

                return $result;
            } catch (Throwable $exception) {
                $this->rollBack();

                $retry = $exception instanceof QueryException && $exception->isDeadlock() && $this->transactions === 0;

                if (! $retry || $attempt >= $attempts) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * Run while holding a lock shared by every server that uses this database.
     *
     * @template T
     *
     * @param Closure(): T $callback
     *
     * @return T
     */
    public function exclusively(string $name, Closure $callback, int $seconds = 60): mixed
    {
        $lock = $this->grammar->lockSql($name, $seconds);

        if ($lock === null) {
            return $callback();
        }

        [$acquire, $release] = $lock;
        $result = array_first($this->select($acquire)[0] ?? []);

        if ($result === 0 || $result === null && $this->driver() === Driver::MySql) {
            throw new LogicException("The lock [{$name}] is held by somebody else.");
        }

        try {
            return $callback();
        } finally {
            $this->select($release);
        }
    }

    public function inTransaction(): bool
    {
        return $this->transactions > 0;
    }

    /**
     * Run now, or after the outermost transaction commits. Never runs if it rolls back.
     *
     * @param Closure(): void $callback
     */
    public function afterCommit(Closure $callback): void
    {
        if ($this->inTransaction()) {
            $this->afterCommit[] = $callback;
        } else {
            $callback();
        }
    }

    /** @param Closure(string, list<mixed>, float): void $listener receives SQL, values and milliseconds */
    public function listen(Closure $listener): void
    {
        $this->listeners[] = $listener;
    }

    /** Undo what a request left open, before the next one uses this connection. */
    public function reset(): void
    {
        while ($this->transactions > 0) {
            $this->rollBack();
        }
    }

    /**
     * From here to endTest() everything happens inside a transaction that is
     * never committed: a test leaves nothing behind, and its code cannot tell.
     */
    public function startTest(): void
    {
        $this->unprepared($this->grammar->beginTransaction());
        $this->isTesting = true;
    }

    public function endTest(): void
    {
        $this->reset();

        if ($this->isTesting) {
            $this->isTesting = false;
            $this->unprepared('ROLLBACK');
        }
    }

    public function disconnect(): void
    {
        $this->isTesting = false;
        $this->statements = [];
        $this->pdo = null;
        $this->transactions = 0;
        $this->afterCommit = [];
    }

    public function pdo(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        $pdo = new PDO($this->config->dsn(), $this->config->username, $this->config->password, $this->config->options + [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);

        foreach ($this->grammar->connectionSetup() as $sql) {
            $pdo->exec($sql);
        }

        return $this->pdo = $pdo;
    }

    /** @param list<mixed> $bindings */
    private function execute(string $sql, array $bindings, bool $reuse = true): PDOStatement
    {
        return $this->measured($sql, $bindings, function () use ($sql, $bindings, $reuse): PDOStatement {
            $statement = $reuse ? $this->prepare($sql) : $this->pdo()->prepare($sql);

            foreach ($bindings as $index => $value) {
                $value = $this->toDatabase($value);
                $statement->bindValue($index + 1, $value, match (true) {
                    is_int($value) => PDO::PARAM_INT,
                    is_bool($value) => PDO::PARAM_BOOL,
                    $value === null => PDO::PARAM_NULL,
                    default => PDO::PARAM_STR,
                });
            }

            $statement->execute();

            return $statement;
        });
    }

    private function prepare(string $sql): PDOStatement
    {
        if (isset($this->statements[$sql])) {
            return $this->statements[$sql];
        }

        if (count($this->statements) >= self::MAX_STATEMENTS) {
            array_shift($this->statements);
        }

        return $this->statements[$sql] = $this->pdo()->prepare($sql);
    }

    /**
     * @template T
     *
     * @param list<mixed> $bindings
     * @param Closure(): T $run
     *
     * @return T
     */
    private function measured(string $sql, array $bindings, Closure $run): mixed
    {
        $start = hrtime(true);

        try {
            $result = $this->reconnecting($sql, $run);
        } catch (PDOException $exception) {
            unset($this->statements[$sql]);

            throw new QueryException($sql, $exception);
        }

        foreach ($this->listeners as $listener) {
            $listener($sql, $bindings, (hrtime(true) - $start) / 1e6);
        }

        return $result;
    }

    /**
     * A worker can find its idle connection closed by the server: open a new one
     * and try again, unless a transaction was lost with it.
     *
     * @template T
     *
     * @param Closure(): T $run
     *
     * @return T
     */
    private function reconnecting(string $sql, Closure $run): mixed
    {
        try {
            return $run();
        } catch (PDOException $exception) {
            if ($this->inTransaction() || ! new QueryException($sql, $exception)->isLostConnection()) {
                throw $exception;
            }

            $this->disconnect();

            return $run();
        }
    }

    private function toDatabase(mixed $value): string|int|float|bool|null
    {
        return match (true) {
            is_bool($value) => $this->grammar->boolean($value),
            $value === null, is_scalar($value) => $value,
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => Clock::toUtc($value)->format($this->grammar->dateFormat()),
            default => throw new LogicException('A value of type ['.get_debug_type($value).'] cannot be sent to the database.'),
        };
    }

    private function isOutermost(int $level): bool
    {
        return $this->transactions === $level && ! $this->isTesting;
    }

    private function begin(): void
    {
        $this->unprepared($this->isOutermost(0) ? $this->grammar->beginTransaction() : "SAVEPOINT level_{$this->transactions}");

        $this->transactions++;
    }

    private function commit(): void
    {
        if ($this->transactions > 1) {
            $this->transactions--;
            $this->unprepared("RELEASE SAVEPOINT level_{$this->transactions}");

            return;
        }

        $this->unprepared($this->isOutermost(1) ? 'COMMIT' : 'RELEASE SAVEPOINT level_0');
        $this->transactions = 0;
        [$callbacks, $this->afterCommit] = [$this->afterCommit, []];

        foreach ($callbacks as $callback) {
            $callback();
        }
    }

    private function rollBack(): void
    {
        // A failed commit can already have closed the transaction.
        if ($this->transactions === 0) {
            return;
        }

        $this->transactions--;

        if ($this->transactions === 0) {
            $this->afterCommit = [];
        }

        try {
            $this->unprepared($this->isOutermost(0) ? 'ROLLBACK' : "ROLLBACK TO SAVEPOINT level_{$this->transactions}");
        } catch (QueryException $exception) {
            // The server already dropped the transaction together with the connection.
            if (! $exception->isLostConnection()) {
                throw $exception;
            }

            $this->disconnect();
        }
    }
}
