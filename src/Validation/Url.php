<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Attribute;

/** An address that starts with http:// or https://. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Url implements Rule
{
    public function check(mixed $value, Context $context): ?Failure
    {
        $valid = is_string($value) && preg_match('#^https?://#i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL) !== false;

        return $valid ? null : new Failure('url');
    }
}
