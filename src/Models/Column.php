<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Attribute;

/** The column of a property, when it is not the same name in snake_case. */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Column
{
    public function __construct(public string $name)
    {
    }
}
