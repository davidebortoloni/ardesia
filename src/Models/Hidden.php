<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Attribute;

/** Never appears in the JSON of the model. */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Hidden
{
}
