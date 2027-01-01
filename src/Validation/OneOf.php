<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Attribute;

/** One of a few fixed values. For values with a name, type the property as an enum instead. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class OneOf implements Rule
{
    /** @var list<scalar> */
    private array $allowed;

    public function __construct(string|int|float|bool ...$allowed)
    {
        $this->allowed = array_values($allowed);
    }

    public function check(mixed $value, Context $context): ?Failure
    {
        return in_array($value, $this->allowed, true) ? null : new Failure('one_of', ['allowed' => implode(', ', $this->allowed)]);
    }
}
