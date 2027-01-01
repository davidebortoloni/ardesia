<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Attribute;

/** A text that matches a whole regular expression, delimiters included. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Pattern implements Rule
{
    public function __construct(public string $regex)
    {
    }

    public function check(mixed $value, Context $context): ?Failure
    {
        return is_string($value) && preg_match($this->regex, $value) === 1 ? null : new Failure('pattern');
    }
}
