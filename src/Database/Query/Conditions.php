<?php

declare(strict_types=1);

namespace Ardesia\Database\Query;

use Ardesia\Database\Grammar\Grammar;
use BackedEnum;
use Closure;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * The conditions of a WHERE, a HAVING or the ON of a join.
 */
class Conditions implements Expression
{
    private const array OPERATORS = ['=', '<', '>', '<=', '>=', '<>', '!=', 'like', 'not like', 'ilike', 'not ilike', '&', '|'];

    /** @var list<array{string, Expression}> */
    private array $conditions = [];

    /**
     * where('name', 'Anna'), where('age', '>=', 18), or a function that groups others in brackets.
     *
     * @param string|Expression|(Closure(self): mixed) $column
     */
    public function where(string|Expression|Closure $column, mixed $operator = null, mixed $value = null): static
    {
        return $this->compare('and', $column, func_num_args() === 2 ? ['=', $operator] : [$operator, $value]);
    }

    /** @param string|Expression|(Closure(self): mixed) $column */
    public function orWhere(string|Expression|Closure $column, mixed $operator = null, mixed $value = null): static
    {
        return $this->compare('or', $column, func_num_args() === 2 ? ['=', $operator] : [$operator, $value]);
    }

    /** @param Closure(self): mixed $conditions */
    public function whereNot(Closure $conditions): static
    {
        $group = new self();
        $conditions($group);

        return $this->add('and', static fn (Grammar $grammar, Bindings $bindings): string => 'not ('.$group->toSql($grammar, $bindings).')');
    }

    /** @param iterable<mixed>|Builder $values */
    public function whereIn(string $column, iterable|Builder $values): static
    {
        return $this->in('and', $column, $values, false);
    }

    /** @param iterable<mixed>|Builder $values */
    public function orWhereIn(string $column, iterable|Builder $values): static
    {
        return $this->in('or', $column, $values, false);
    }

    /** @param iterable<mixed>|Builder $values */
    public function whereNotIn(string $column, iterable|Builder $values): static
    {
        return $this->in('and', $column, $values, true);
    }

    public function whereNull(string $column): static
    {
        return $this->add('and', static fn (Grammar $grammar): string => $grammar->column($column).' is null');
    }

    public function orWhereNull(string $column): static
    {
        return $this->add('or', static fn (Grammar $grammar): string => $grammar->column($column).' is null');
    }

    public function whereNotNull(string $column): static
    {
        return $this->add('and', static fn (Grammar $grammar): string => $grammar->column($column).' is not null');
    }

    public function whereBetween(string $column, mixed $from, mixed $to): static
    {
        return $this->add('and', static fn (Grammar $grammar, Bindings $bindings): string => "{$grammar->column($column)} between {$bindings->add($from)} and {$bindings->add($to)}");
    }

    public function whereColumn(string $first, string $operator, string $second): static
    {
        $operator = self::operator($operator);

        return $this->add('and', static fn (Grammar $grammar): string => "{$grammar->column($first)} {$operator} {$grammar->column($second)}");
    }

    /** The text appears anywhere in the column. Its % and _ are searched as they are. */
    public function whereContains(string $column, string $text): static
    {
        $pattern = '%'.addcslashes($text, '\\%_').'%';

        return $this->add('and', static fn (Grammar $grammar, Bindings $bindings): string => $grammar->contains($column, $bindings->add($pattern)));
    }

    public function whereExists(Builder $query): static
    {
        return $this->add('and', static fn (Grammar $grammar, Bindings $bindings): string => 'exists ('.$query->toSql($grammar, $bindings).')');
    }

    public function whereNotExists(Builder $query): static
    {
        return $this->add('and', static fn (Grammar $grammar, Bindings $bindings): string => 'not exists ('.$query->toSql($grammar, $bindings).')');
    }

    /** @param list<mixed> $bindings */
    public function whereRaw(string $sql, array $bindings = []): static
    {
        $this->conditions[] = ['and', new Raw($sql, $bindings)];

        return $this;
    }

    public function hasConditions(): bool
    {
        return $this->conditions !== [];
    }

    public function toSql(Grammar $grammar, Bindings $bindings): string
    {
        $sql = '';

        foreach ($this->conditions as $index => [$boolean, $condition]) {
            $sql .= ($index === 0 ? '' : " {$boolean} ").$condition->toSql($grammar, $bindings);
        }

        return $sql;
    }

    /** @param Closure(Grammar, Bindings): string $write */
    private function add(string $boolean, Closure $write): static
    {
        $this->conditions[] = [$boolean, new Condition($write)];

        return $this;
    }

    /**
     * @param string|Expression|(Closure(self): mixed) $column
     * @param array{mixed, mixed} $comparison
     */
    private function compare(string $boolean, string|Expression|Closure $column, array $comparison): static
    {
        if ($column instanceof Closure) {
            $group = new self();
            $column($group);

            return $group->hasConditions()
                ? $this->add($boolean, static fn (Grammar $grammar, Bindings $bindings): string => '('.$group->toSql($grammar, $bindings).')')
                : $this;
        }

        [$operator, $value] = $comparison;
        $operator = self::operator($operator);

        if ($value === null) {
            $check = match ($operator) {
                '=' => 'is null',
                '<>', '!=' => 'is not null',
                default => throw new InvalidArgumentException("Null cannot be compared with [{$operator}]."),
            };

            return $this->add($boolean, static fn (Grammar $grammar, Bindings $bindings): string => self::name($column, $grammar, $bindings)." {$check}");
        }

        // An array here usually comes straight from a request: refuse it instead of guessing.
        if (! is_scalar($value) && ! $value instanceof DateTimeInterface && ! $value instanceof BackedEnum && ! $value instanceof Expression) {
            throw new InvalidArgumentException('A condition cannot compare with ['.get_debug_type($value).']. Use whereIn() for many values.');
        }

        return $this->add($boolean, static function (Grammar $grammar, Bindings $bindings) use ($column, $operator, $value): string {
            $name = self::name($column, $grammar, $bindings);
            $right = match (true) {
                $value instanceof Builder => '('.$value->toSql($grammar, $bindings).')',
                $value instanceof Expression => $value->toSql($grammar, $bindings),
                default => $bindings->add($value),
            };

            return "{$name} {$operator} {$right}";
        });
    }

    /** @param iterable<mixed>|Builder $values */
    private function in(string $boolean, string $column, iterable|Builder $values, bool $not): static
    {
        $operator = $not ? 'not in' : 'in';

        if ($values instanceof Builder) {
            return $this->add($boolean, static fn (Grammar $grammar, Bindings $bindings): string => "{$grammar->column($column)} {$operator} (".$values->toSql($grammar, $bindings).')');
        }

        $values = is_array($values) ? array_values($values) : iterator_to_array($values, false);

        // "in ()" is not valid SQL: nothing is in an empty list.
        return $this->add($boolean, $values === []
            ? static fn (): string => $not ? '1 = 1' : '0 = 1'
            : static fn (Grammar $grammar, Bindings $bindings): string => "{$grammar->column($column)} {$operator} ({$bindings->list($values)})");
    }

    private static function name(string|Expression $column, Grammar $grammar, Bindings $bindings): string
    {
        return is_string($column) ? $grammar->column($column) : $column->toSql($grammar, $bindings);
    }

    private static function operator(mixed $operator): string
    {
        $known = is_string($operator) ? strtolower($operator) : '';

        return in_array($known, self::OPERATORS, true)
            ? $known
            : throw new InvalidArgumentException('Unknown operator ['.(is_scalar($operator) ? $operator : get_debug_type($operator)).'].');
    }
}
