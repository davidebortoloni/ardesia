<?php

declare(strict_types=1);

namespace Ardesia\Config;

use RuntimeException;

final class ConfigException extends RuntimeException
{
    public static function missing(string $key): self
    {
        return new self("The environment variable [{$key}] is required but not set.");
    }

    public static function invalid(string $key, string $expected): self
    {
        return new self("The environment variable [{$key}] must be {$expected}.");
    }

    public static function notAConfigFile(string $path): self
    {
        return new self("[{$path}] must return a function that receives Env and returns a configuration object.");
    }
}
