<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Ardesia\Database\Database;
use Ardesia\Routing\RouteMatch;
use Attribute;

/**
 * No row has this value yet. The database still needs a unique index: two
 * requests at the same moment would both pass this check.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Unique implements Rule
{
    /** @param string|null $except the route parameter with the id of the row being changed */
    public function __construct(
        public string $table,
        public string $column,
        public ?string $except = null,
        public string $key = 'id',
    ) {
    }

    public function check(mixed $value, Context $context): ?Failure
    {
        $query = $context->container->make(Database::class)->table($this->table)->where($this->column, $value);

        if ($this->except !== null && $context->container->has(RouteMatch::class)) {
            $id = $context->container->make(RouteMatch::class)->parameters[$this->except] ?? null;
            $id === null || $query->where($this->key, '!=', $id);
        }

        return $query->exists() ? new Failure('unique') : null;
    }
}
