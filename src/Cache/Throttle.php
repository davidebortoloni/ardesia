<?php

declare(strict_types=1);

namespace Ardesia\Cache;

use Ardesia\Auth\Auth;
use Ardesia\Auth\AuthConfig;
use Ardesia\Container\Container;
use Ardesia\Http\HttpException;
use Ardesia\Http\Middleware\Configured;
use Ardesia\Http\Middleware\Middleware;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Closure;

/**
 * Allows a number of requests in a time, for each user or address:
 * Throttle::perMinute(60) on a route or a group.
 */
final readonly class Throttle implements Middleware
{
    public function __construct(
        private RateLimiter $limiter,
        private Container $scope,
        private int $limit = 60,
        private int $seconds = 60,
        private string $name = '',
    ) {
    }

    /** @param string $name routes with the same name share the count */
    public static function perMinute(int $limit, string $name = ''): Configured
    {
        return new Configured(self::class, ['limit' => $limit, 'seconds' => 60, 'name' => $name]);
    }

    public static function perHour(int $limit, string $name = ''): Configured
    {
        return new Configured(self::class, ['limit' => $limit, 'seconds' => 3600, 'name' => $name]);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $who = $this->scope->has(AuthConfig::class) ? $this->scope->make(Auth::class)->id() : null;
        $key = ($this->name === '' ? $request->method->value.$request->path : $this->name).'|'.($who === null ? "ip:{$request->ip}" : "user:{$who}");
        $left = $this->limiter->hit($key, $this->limit, $this->seconds);
        $wait = (string) $this->limiter->secondsLeft($this->seconds);

        if ($left < 0) {
            throw new HttpException(429, headers: ['Retry-After' => $wait, 'X-RateLimit-Limit' => (string) $this->limit, 'X-RateLimit-Remaining' => '0']);
        }

        return $next($request)->withHeader('X-RateLimit-Limit', (string) $this->limit)->withHeader('X-RateLimit-Remaining', (string) $left);
    }
}
