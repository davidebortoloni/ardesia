<?php

declare(strict_types=1);

namespace Ardesia\Validation;

/**
 * A check on one value, written as an attribute next to the property.
 */
interface Rule
{
    /**
     * Called only with a value that already has the type of the property.
     *
     * @return Failure|null null when the value is fine
     */
    public function check(mixed $value, Context $context): ?Failure;
}
