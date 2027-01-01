<?php

declare(strict_types=1);

namespace Ardesia\Cache;

use Ardesia\Config\Env;
use SensitiveParameter;

final readonly class CacheConfig
{
    public function __construct(
        public CacheDriver $driver = CacheDriver::File,
        public string $prefix = '',
        public string $redisHost = '127.0.0.1',
        public int $redisPort = 6379,
        #[SensitiveParameter]
        public string $redisPassword = '',
    ) {
    }

    public static function fromEnv(Env $env): self
    {
        return new self(
            $env->enum('CACHE_DRIVER', CacheDriver::File),
            $env->string('CACHE_PREFIX', $env->string('APP_NAME', 'ardesia').':'),
            $env->string('REDIS_HOST', '127.0.0.1'),
            $env->int('REDIS_PORT', 6379),
            $env->string('REDIS_PASSWORD', ''),
        );
    }
}
