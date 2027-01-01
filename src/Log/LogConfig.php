<?php

declare(strict_types=1);

namespace Ardesia\Log;

use Ardesia\Config\Env;

final readonly class LogConfig
{
    public function __construct(
        public string $path = 'php://stderr',
        public Level $level = Level::Debug,
    ) {
    }

    public static function fromEnv(Env $env): self
    {
        return new self($env->string('LOG_PATH', 'php://stderr'), $env->enum('LOG_LEVEL', Level::Debug));
    }
}
