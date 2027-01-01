<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Ardesia\Database\Connection;
use Ardesia\Database\Query\Builder;

/**
 * The pairs that connect one model to others through a table in the middle.
 */
final readonly class Links
{
    public function __construct(
        private Connection $connection,
        private string $table,
        private string $foreignKey,
        private string $relatedKey,
        private int|string $owner,
    ) {
    }

    /**
     * @param iterable<int|string|Model> $related
     * @param array<string, mixed> $with other columns of the table in the middle
     */
    public function attach(iterable $related, array $with = []): void
    {
        $rows = array_map(fn (int|string $id): array => [$this->foreignKey => $this->owner, $this->relatedKey => $id, ...$with], self::ids($related));

        $this->connection->table($this->table)->insert($rows);
    }

    /** @param iterable<int|string|Model>|null $related everything when null */
    public function detach(?iterable $related = null): int
    {
        $query = $this->query();

        return $related === null ? $query->delete() : $query->whereIn($this->relatedKey, self::ids($related))->delete();
    }

    /**
     * Link exactly these, adding and removing only what changed.
     *
     * @param iterable<int|string|Model> $related
     *
     * @return array{attached: list<int|string>, detached: list<int|string>}
     */
    public function sync(iterable $related): array
    {
        $wanted = self::ids($related);
        $current = self::ids($this->query()->pluck($this->relatedKey)->all());
        $attached = array_values(array_diff($wanted, $current));
        $detached = array_values(array_diff($current, $wanted));

        $this->connection->transaction(function () use ($attached, $detached): void {
            $detached === [] || $this->detach($detached);
            $attached === [] || $this->attach($attached);
        });

        return ['attached' => $attached, 'detached' => $detached];
    }

    /** @return Builder<array<string, mixed>> */
    private function query(): Builder
    {
        return $this->connection->table($this->table)->where($this->foreignKey, $this->owner);
    }

    /**
     * @param iterable<mixed> $related
     *
     * @return list<int|string>
     */
    private static function ids(iterable $related): array
    {
        $ids = [];

        foreach ($related as $item) {
            $id = $item instanceof Model ? $item->key() : $item;

            if (! is_int($id) && ! is_string($id)) {
                throw new ModelException('Only saved models and ids can be linked.');
            }

            $ids[$id] = $id;
        }

        return array_values($ids);
    }
}
