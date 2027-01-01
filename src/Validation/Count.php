<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Attribute;

/** The number of items of a list. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Count implements Rule
{
    public function __construct(public ?int $min = null, public ?int $max = null)
    {
    }

    public function check(mixed $value, Context $context): ?Failure
    {
        $count = is_array($value) ? count($value) : 0;

        return match (true) {
            $this->min !== null && $count < $this->min => new Failure('count.min', ['min' => $this->min]),
            $this->max !== null && $count > $this->max => new Failure('count.max', ['max' => $this->max]),
            default => null,
        };
    }
}
