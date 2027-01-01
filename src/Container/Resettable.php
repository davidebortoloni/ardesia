<?php

declare(strict_types=1);

namespace Ardesia\Container;

/**
 * A shared service that must be cleaned after every request or job.
 */
interface Resettable
{
    public function reset(): void;
}
