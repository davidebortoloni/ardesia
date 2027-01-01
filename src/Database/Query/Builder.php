<?php

declare(strict_types=1);

namespace Ardesia\Database\Query;

use Ardesia\Database\Connection;
use Ardesia\Database\Grammar\Grammar;
use Ardesia\Pagination\CursorPage;
use Ardesia\Pagination\CursorRequest;
use Ardesia\Pagination\Page;
use Ardesia\Pagination\PageRequest;
use Ardesia\Support\Collection;
use Closure;
use Generator;
use LogicException;

/**
 * Builds and runs SQL. Names are quoted and values are always bound.
 *
 * @phpstan-type Row array<string, mixed>
 *
 * @template T = array<string, mixed> what a row becomes
 */
class Builder extends Conditions
{
    /** @var list<string|Expression> */
    public private(set) array $columns = [];

    public private(set) bool $isDistinct = false;

    public private(set) string|self|null $source = null;

    public private(set) ?string $sourceAlias = null;

    /** @var list<Join> */
    public private(set) array $joins = [];

    /** @var list<string> */
    public private(set) array $groups = [];

    public private(set) ?Conditions $having = null;

    /** @var list<array{string|Expression, Direction}> */
    public private(set) array $orders = [];

    public private(set) ?int $limit = null;

    public private(set) ?int $offset = null;

    public private(set) ?Lock $lock = null;

    /** @var list<array{string, self}> */
    public private(set) array $unions = [];

    public function __construct(public readonly Connection $connection)
    {
    }

    public function __clone()
    {
        $this->having = $this->having === null ? null : clone $this->having;
    }

    public function from(string|self $source, ?string $alias = null): static
    {
        if ($source instanceof self && $alias === null) {
            throw new LogicException('A query used as a table needs an alias.');
        }

        $this->source = $source;
        $this->sourceAlias = $alias;

        return $this;
    }

    public function select(string|Expression ...$columns): static
    {
        $this->columns = array_values($columns);

        return $this;
    }

    public function addSelect(string|Expression ...$columns): static
    {
        $this->columns = [...$this->columns, ...array_values($columns)];

        return $this;
    }

    /** @param list<mixed> $bindings */
    public function selectRaw(string $sql, array $bindings = []): static
    {
        return $this->addSelect(new Raw($sql, $bindings));
    }

    /** Add the single value of another query as a column. */
    public function selectSub(self $query, string $as): static
    {
        return $this->addSelect(new Condition(static fn (Grammar $grammar, Bindings $bindings): string => '('.$query->toSql($grammar, $bindings).') as '.$grammar->name($as)));
    }

    public function distinct(): static
    {
        $this->isDistinct = true;

        return $this;
    }

    /** @param string|(Closure(Join): mixed) $first */
    public function join(string $table, string|Closure $first, string $operator = '=', string $second = '', string $type = 'inner'): static
    {
        $join = new Join($type, $table);
        $first instanceof Closure ? $first($join) : $join->on($first, $operator, $second);
        $this->joins[] = $join;

        return $this;
    }

    /** @param string|(Closure(Join): mixed) $first */
    public function leftJoin(string $table, string|Closure $first, string $operator = '=', string $second = ''): static
    {
        return $this->join($table, $first, $operator, $second, 'left');
    }

    public function groupBy(string ...$columns): static
    {
        $this->groups = [...$this->groups, ...array_values($columns)];

        return $this;
    }

    /** @param Closure(Conditions): mixed $conditions */
    public function having(Closure $conditions): static
    {
        $this->having ??= new Conditions();
        $conditions($this->having);

        return $this;
    }

    public function orderBy(string|Expression $column, Direction $direction = Direction::Ascending): static
    {
        $this->orders[] = [$column, $direction];

        return $this;
    }

    public function orderByDesc(string|Expression $column): static
    {
        return $this->orderBy($column, Direction::Descending);
    }

    public function inRandomOrder(): static
    {
        return $this->orderBy(new Condition(static fn (Grammar $grammar): string => $grammar->random()));
    }

    /** Forget the order, and use this one instead when given. */
    public function reorder(string|Expression|null $column = null, Direction $direction = Direction::Ascending): static
    {
        $this->orders = $column === null ? [] : [[$column, $direction]];

        return $this;
    }

    public function limit(?int $limit): static
    {
        $this->limit = $limit === null ? null : max($limit, 0);

        return $this;
    }

    public function offset(?int $offset): static
    {
        $this->offset = $offset === null ? null : max($offset, 0);

        return $this;
    }

    public function union(self $query, bool $all = false): static
    {
        $this->unions[] = [$all ? 'union all' : 'union', $query];

        return $this;
    }

    public function lock(Lock $lock = Lock::ForUpdate): static
    {
        $this->lock = $lock;

        return $this;
    }

    /** @param Closure(static): mixed $callback */
    public function when(bool $condition, Closure $callback): static
    {
        if ($condition) {
            $callback($this);
        }

        return $this;
    }

    public function toSql(Grammar $grammar, Bindings $bindings): string
    {
        return $grammar->select($this, $bindings);
    }

    public function conditionsToSql(Grammar $grammar, Bindings $bindings): string
    {
        return parent::toSql($grammar, $bindings);
    }

    /** @return array{string, list<mixed>} the SQL and its values, to look at them */
    public function compile(): array
    {
        $bindings = new Bindings();

        return [$this->toSql($this->connection->grammar, $bindings), $bindings->values];
    }

    /** @return Collection<int, T> */
    public function get(): Collection
    {
        return new Collection($this->items($this->rows()));
    }

    /** @return list<Row> the rows as the database sent them */
    public function rows(): array
    {
        return $this->connection->select(...$this->compile());
    }

    /** @return Generator<int, T> one at a time, without loading them all */
    public function cursor(): Generator
    {
        foreach ($this->connection->cursor(...$this->compile()) as $row) {
            yield $this->items([$row])[0];
        }
    }

    /** @return T|null */
    public function first(): mixed
    {
        return $this->items((clone $this)->limit(1)->rows())[0] ?? null;
    }

    /** @return T */
    public function firstOrFail(): mixed
    {
        return $this->first() ?? throw new RecordNotFound($this->itemName());
    }

    /** @return T|null */
    public function find(int|string $id, string $column = 'id'): mixed
    {
        return (clone $this)->where($column, $id)->first();
    }

    public function value(string $column): mixed
    {
        $row = (clone $this)->select($column)->limit(1)->rows()[0] ?? null;

        return $row === null ? null : array_first($row);
    }

    /** @return Collection<array-key, mixed> the values of a column, by another column when given */
    public function pluck(string $column, ?string $key = null): Collection
    {
        $rows = (clone $this)->select(...array_filter([$column, $key]))->rows();

        return new Collection(array_column($rows, self::unqualified($column), $key === null ? null : self::unqualified($key)));
    }

    public function exists(): bool
    {
        return (clone $this)->reorder()->select(new Raw('1'))->limit(1)->rows() !== [];
    }

    public function count(string $column = '*'): int
    {
        return (int) $this->aggregate('count', $column);
    }

    public function sum(string $column): int|float
    {
        return $this->aggregate('sum', $column) ?? 0;
    }

    public function avg(string $column): ?float
    {
        $average = $this->aggregate('avg', $column);

        return $average === null ? null : (float) $average;
    }

    public function min(string $column): mixed
    {
        return $this->aggregateValue('min', $column);
    }

    public function max(string $column): mixed
    {
        return $this->aggregateValue('max', $column);
    }

    /** @return Page<T> */
    public function paginate(PageRequest $request): Page
    {
        $total = $this->count();
        $rows = $total === 0 ? [] : (clone $this)->limit($request->size)->offset($request->offset())->rows();

        return new Page($this->items($rows), $total, $request);
    }

    /**
     * Pages that stay fast and stable on very large tables. Needs an order that
     * ends with a unique column.
     *
     * @return CursorPage<T>
     */
    public function cursorPaginate(CursorRequest $request): CursorPage
    {
        $query = clone $this;
        $columns = [];

        foreach ($this->orders as [$column, $direction]) {
            $columns[] = is_string($column) ? [$column, $direction] : throw new LogicException('Cursor pagination orders by column names only.');
        }

        if ($columns === []) {
            throw new LogicException('Cursor pagination needs an order.');
        }

        $values = $request->values(count($columns));

        if ($values !== null) {
            // (a, b) after (x, y) means: a > x, or a = x and b > y.
            $query->where(static function (Conditions $any) use ($columns, $values): void {
                foreach ($columns as $index => [$column, $direction]) {
                    $any->orWhere(static function (Conditions $all) use ($columns, $values, $index, $column, $direction): void {
                        foreach (array_slice($columns, 0, $index) as $before => [$equal]) {
                            $all->where($equal, '=', $values[$before]);
                        }

                        $all->where($column, $direction === Direction::Ascending ? '>' : '<', $values[$index]);
                    });
                }
            });
        }

        $rows = $query->limit($request->size + 1)->rows();
        $last = count($rows) > $request->size ? $rows[$request->size - 1] : null;
        $next = $last === null ? null : array_map(static fn (array $column): mixed => $last[self::unqualified($column[0])] ?? null, $columns);

        return new CursorPage($this->items(array_slice($rows, 0, $request->size)), $request, $next);
    }

    /**
     * Work through a large table in blocks, safely even if the rows change meanwhile.
     *
     * @param Closure(Collection<int, T>): mixed $callback return false to stop
     */
    public function chunkById(int $size, Closure $callback, string $column = 'id'): void
    {
        $last = null;

        do {
            $query = (clone $this)->reorder($column)->limit($size);
            $rows = ($last === null ? $query : $query->where($column, '>', $last))->rows();

            if ($rows === [] || $callback(new Collection($this->items($rows))) === false) {
                return;
            }

            $last = array_last($rows)[self::unqualified($column)] ?? throw new LogicException("The rows need the column [{$column}].");
        } while (count($rows) === $size);
    }

    /** @param Row|list<Row> $values one row, or many with the same columns */
    public function insert(array $values): int
    {
        $rows = self::toRows($values);

        return $rows === [] ? 0 : $this->write(fn (Grammar $grammar, Bindings $bindings): string => $grammar->insert($this->table(), $rows, $bindings));
    }

    /** @param Row $values */
    public function insertGetId(array $values, string $key = 'id'): int
    {
        $bindings = new Bindings();
        $grammar = $this->connection->grammar;
        $sql = $grammar->insert($this->table(), [$values], $bindings);

        if (! $grammar->supportsReturning()) {
            $this->connection->affect($sql, $bindings->values);

            return $this->connection->lastInsertId();
        }

        $id = $this->connection->select("{$sql} returning {$grammar->name($key)}", $bindings->values)[0][$key] ?? 0;

        return is_numeric($id) ? (int) $id : 0;
    }

    /** @param Row|list<Row> $values rows that would break a unique index are skipped */
    public function insertOrIgnore(array $values): int
    {
        $rows = self::toRows($values);

        return $rows === [] ? 0 : $this->write(fn (Grammar $grammar, Bindings $bindings): string => $grammar->insertOrIgnore($this->table(), $rows, $bindings));
    }

    /**
     * Insert the rows, or update the ones that already exist.
     *
     * @param Row|list<Row> $values
     * @param non-empty-list<string> $uniqueBy
     * @param list<string>|null $update columns to update; all the others when null
     */
    public function upsert(array $values, array $uniqueBy, ?array $update = null): int
    {
        $rows = self::toRows($values);

        if ($rows === []) {
            return 0;
        }

        $update ??= array_values(array_diff(array_keys($rows[0]), $uniqueBy));

        return $this->write(fn (Grammar $grammar, Bindings $bindings): string => $grammar->upsert($this->table(), $rows, $uniqueBy, $update, $bindings));
    }

    /** @param Row $values */
    public function update(array $values): int
    {
        return $values === [] ? 0 : $this->write(fn (Grammar $grammar, Bindings $bindings): string => $grammar->update($this->onlyConditions('update'), $values, $bindings));
    }

    /** @param Row $also other columns to update at the same time */
    public function increment(string $column, int|float $by = 1, array $also = []): int
    {
        $add = new Condition(static fn (Grammar $grammar, Bindings $bindings): string => "{$grammar->column($column)} + {$bindings->add($by)}");

        return $this->update([$column => $add, ...$also]);
    }

    /** @param Row $also */
    public function decrement(string $column, int|float $by = 1, array $also = []): int
    {
        return $this->increment($column, -$by, $also);
    }

    public function delete(): int
    {
        return $this->write(fn (Grammar $grammar, Bindings $bindings): string => $grammar->delete($this->onlyConditions('delete'), $bindings));
    }

    public function table(): string
    {
        return is_string($this->source) ? $this->source : throw new LogicException('This query has no table.');
    }

    /**
     * @param list<Row> $rows
     *
     * @return list<T>
     */
    protected function items(array $rows): array
    {
        /** @var list<T> */
        return $rows;
    }

    protected function itemName(): string
    {
        return 'Record';
    }

    /** posts.title arrives from the database as title. */
    protected static function unqualified(string $column): string
    {
        return substr((string) strrchr('.'.$column, '.'), 1);
    }

    private function aggregateValue(string $function, string $column): mixed
    {
        $query = clone $this;
        $query->orders = [];
        $write = static fn (Grammar $grammar): string => "{$function}(".($column === '*' ? '*' : $grammar->column($column)).') as aggregate';

        // Groups, limits and unions change what is counted: count the result instead.
        if ($query->groups !== [] || $query->isDistinct || $query->limit !== null || $query->offset !== null || $query->unions !== []) {
            $query = new self($this->connection)->from($query, 'counted');
        }

        return $query->select(new Condition($write))->rows()[0]['aggregate'] ?? null;
    }

    private function aggregate(string $function, string $column): int|float|null
    {
        $value = $this->aggregateValue($function, $column);

        return is_numeric($value) ? $value + 0 : null;
    }

    /** @param Closure(Grammar, Bindings): string $write */
    private function write(Closure $write): int
    {
        $bindings = new Bindings();
        $sql = $write($this->connection->grammar, $bindings);

        return $this->connection->affect($sql, $bindings->values);
    }

    /** Ignoring a limit or a join here would change rows nobody meant to touch. */
    private function onlyConditions(string $action): self
    {
        if ($this->joins !== [] || $this->limit !== null || $this->offset !== null || $this->groups !== [] || $this->unions !== []) {
            throw new LogicException("An {$action} supports only conditions: select the ids first, then use whereIn().");
        }

        return $this;
    }

    /**
     * @param Row|list<Row> $values
     *
     * @return list<Row>
     */
    private static function toRows(array $values): array
    {
        /** @var list<Row> $rows */
        $rows = array_is_list($values) ? $values : [$values];

        foreach ($rows as $row) {
            if (array_keys($row) !== array_keys($rows[0])) {
                throw new LogicException('All the rows of an insert need the same columns, in the same order.');
            }
        }

        return $rows;
    }
}
