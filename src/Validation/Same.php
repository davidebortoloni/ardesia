<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Attribute;

/** The same value as another field, as for a repeated password. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Same implements Rule
{
    public function __construct(public string $field)
    {
    }

    public function check(mixed $value, Context $context): ?Failure
    {
        return $value === ($context->input[$this->field] ?? null) ? null : new Failure('same', ['other' => str_replace('_', ' ', $this->field)]);
    }
}
