<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Attribute;

/** The smallest and the largest number. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Range implements Rule
{
    public function __construct(public int|float|null $min = null, public int|float|null $max = null)
    {
    }

    public function check(mixed $value, Context $context): ?Failure
    {
        return match (true) {
            $this->min !== null && $value < $this->min => new Failure('range.min', ['min' => $this->min]),
            $this->max !== null && $value > $this->max => new Failure('range.max', ['max' => $this->max]),
            default => null,
        };
    }
}
