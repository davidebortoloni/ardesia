<?php

declare(strict_types=1);

namespace Ardesia\Session;

use Ardesia\Config\Env;
use Ardesia\Http\SameSite;

final readonly class SessionConfig
{
    public function __construct(
        public SessionDriver $driver = SessionDriver::File,
        /** Minutes without a request after which the session ends. */
        public int $minutes = 120,
        public string $cookie = 'session',
        public ?string $domain = null,
        public SameSite $sameSite = SameSite::Lax,
    ) {
    }

    public static function fromEnv(Env $env): self
    {
        return new self($env->enum('SESSION_DRIVER', SessionDriver::File), $env->int('SESSION_MINUTES', 120));
    }
}
