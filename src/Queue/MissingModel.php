<?php

declare(strict_types=1);

namespace Ardesia\Queue;

use RuntimeException;

/** A job is about a row that no longer exists: there is nothing left to do. */
final class MissingModel extends RuntimeException
{
    public function __construct(string $class, int|string $key)
    {
        parent::__construct("The job is about {$class} {$key}, which no longer exists.");
    }
}
