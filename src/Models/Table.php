<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Attribute;

/** The table of a model, when it is not the plural of the class name. */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Table
{
    public function __construct(public ?string $name = null, public ?string $connection = null)
    {
    }
}
