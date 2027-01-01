<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Attribute;

/**
 * Deleting only fills a date, and queries skip the rows that have one.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class SoftDeletes
{
    public function __construct(public string $column = 'deleted_at')
    {
    }
}
