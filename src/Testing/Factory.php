<?php

declare(strict_types=1);

namespace Ardesia\Testing;

use Ardesia\Models\Model;
use Ardesia\Support\Collection;
use Closure;

/**
 * Makes models with invented values, for tests and seeders:
 * new PostFactory()->create(title: 'Slate').
 *
 * @template T of Model

 */
abstract readonly class Factory
{
    /** @param array<string, mixed> $state the values that win over the invented ones */
    final public function __construct(private array $state = [])
    {
    }

    /** @return class-string<T> */
    abstract protected function model(): string;

    /**
     * The values of one model. Another factory makes the model of a relation,
     * a function receives the values before it.
     *
     * @return array<string, mixed>
     */
    abstract protected function values(Fake $fake): array;

    /** The same factory with other values: what a method like published() returns. */
    public function with(mixed ...$values): static
    {
        /** @var array<string, mixed> $values */
        return clone($this, ['state' => [...$this->state, ...$values]]);
    }

    /** @return T a model that is not in the database, and its relations neither */
    public function make(mixed ...$values): Model
    {
        /** @var array<string, mixed> $values */
        return $this->build($values, false);
    }

    /** @return T a saved model */
    public function create(mixed ...$values): Model
    {
        /** @var array<string, mixed> $values */
        return $this->build($values, true)->save();
    }

    /** @return Collection<int, T> as many saved models */
    public function many(int $count, mixed ...$values): Collection
    {
        $models = [];

        for ($number = 0; $number < $count; $number++) {
            $models[] = $this->create(...$values);
        }

        return new Collection($models);
    }

    /**
     * @param array<string, mixed> $given
     *
     * @return T
     */
    private function build(array $given, bool $save): Model
    {
        $values = [];

        foreach ([...$this->values(new Fake()), ...$this->state, ...$given] as $name => $value) {
            $values[$name] = match (true) {
                $value instanceof self => $save ? $value->create() : $value->make(),
                $value instanceof Closure => $value($values),
                default => $value,
            };
        }

        return new ($this->model())(...$values);
    }
}
