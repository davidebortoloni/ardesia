<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Attribute;

/** An email address. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Email implements Rule
{
    public function check(mixed $value, Context $context): ?Failure
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) === false ? new Failure('email') : null;
    }
}
