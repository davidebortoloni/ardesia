<?php

declare(strict_types=1);

namespace Ardesia\Queue;

use Ardesia\Config\Env;

final readonly class QueueConfig
{
    public function __construct(public QueueDriver $driver = QueueDriver::Sync)
    {
    }

    public static function fromEnv(Env $env): self
    {
        return new self($env->enum('QUEUE_DRIVER', QueueDriver::Sync));
    }
}
