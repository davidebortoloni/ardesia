<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Attribute;

/** A list without repeated items. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Distinct implements Rule
{
    public function check(mixed $value, Context $context): ?Failure
    {
        return is_array($value) && count($value) !== count(array_unique($value, SORT_REGULAR)) ? new Failure('distinct') : null;
    }
}
