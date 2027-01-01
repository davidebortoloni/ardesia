<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Ardesia\Support\Uuid as Text;
use Attribute;

/** A UUID of any version. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Uuid implements Rule
{
    public function check(mixed $value, Context $context): ?Failure
    {
        return is_string($value) && Text::isValid($value) ? null : new Failure('uuid');
    }
}
