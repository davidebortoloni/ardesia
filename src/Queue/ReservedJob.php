<?php

declare(strict_types=1);

namespace Ardesia\Queue;

final readonly class ReservedJob
{
    public function __construct(
        public int $id,
        public string $queue,
        public string $payload,
        /** This one included. */
        public int $attempt,
    ) {
    }
}
