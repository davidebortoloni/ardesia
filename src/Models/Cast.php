<?php

declare(strict_types=1);

namespace Ardesia\Models;

/**
 * An attribute that changes how a property is stored.
 */
interface Cast
{
    /** Called with the value of the column, never with null. */
    public function fromDatabase(mixed $value): mixed;

    /** Called with the value of the property, never with null. */
    public function toDatabase(mixed $value): mixed;
}
