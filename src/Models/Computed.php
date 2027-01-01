<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Attribute;

/** Comes from the query, as a count does, and is never written to the table. */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Computed
{
}
