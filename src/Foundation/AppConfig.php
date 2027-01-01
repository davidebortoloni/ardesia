<?php

declare(strict_types=1);

namespace Ardesia\Foundation;

use Ardesia\Config\Env;
use SensitiveParameter;

final readonly class AppConfig
{
    public function __construct(
        public string $name = 'Ardesia',
        public Environment $environment = Environment::Production,
        public bool $debug = false,
        public string $url = 'http://localhost',
        #[SensitiveParameter]
        public string $key = '',
        public string $timezone = 'UTC',
        public string $locale = 'en',
    ) {
    }

    public static function fromEnv(Env $env): self
    {
        return new self(
            name: $env->string('APP_NAME', 'Ardesia'),
            environment: $env->enum('APP_ENV', Environment::Production),
            debug: $env->bool('APP_DEBUG', false),
            url: rtrim($env->string('APP_URL', 'http://localhost'), '/'),
            key: $env->string('APP_KEY', ''),
            timezone: $env->string('APP_TIMEZONE', 'UTC'),
            locale: $env->string('APP_LOCALE', 'en'),
        );
    }
}
