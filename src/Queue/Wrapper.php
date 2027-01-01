<?php

declare(strict_types=1);

namespace Ardesia\Queue;

/** A job that only carries something else, whose Queued attribute it follows. */
interface Wrapper
{
    /** @return class-string */
    public function wrapped(): string;
}
