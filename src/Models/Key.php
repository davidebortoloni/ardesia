<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Attribute;

/** The property that identifies a row, when it is not called id. */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Key
{
}
