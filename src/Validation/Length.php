<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Attribute;

/** The number of characters of a text. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Length implements Rule
{
    public function __construct(public ?int $min = null, public ?int $max = null)
    {
    }

    public function check(mixed $value, Context $context): ?Failure
    {
        $length = is_string($value) ? mb_strlen($value) : 0;

        return match (true) {
            $this->min !== null && $length < $this->min => new Failure('length.min', ['min' => $this->min]),
            $this->max !== null && $length > $this->max => new Failure('length.max', ['max' => $this->max]),
            default => null,
        };
    }
}
