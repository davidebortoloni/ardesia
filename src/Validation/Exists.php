<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Ardesia\Database\Database;
use Attribute;

/** A row with this value exists. With a list, every item must exist. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Exists implements Rule
{
    public function __construct(public string $table, public string $column = 'id')
    {
    }

    public function check(mixed $value, Context $context): ?Failure
    {
        $values = is_array($value) ? array_values(array_unique($value, SORT_REGULAR)) : [$value];
        $found = $context->container->make(Database::class)->table($this->table)->select($this->column)->distinct()->whereIn($this->column, $values)->count();

        return $found === count($values) ? null : new Failure('exists');
    }
}
