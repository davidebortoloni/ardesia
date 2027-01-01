<?php

declare(strict_types=1);

use App\Models\User;
use Ardesia\Auth\Authenticate;
use Ardesia\Auth\CurrentUser;
use Ardesia\Cache\Throttle;
use Ardesia\Routing\Router;

// The API. Its clients send a token, made for them by Ardesia\Auth\Tokens.
return static function (Router $route): void {
    $route->prefix('/api')->middleware(Throttle::perMinute(60))->group(static function (Router $route): void {
        $route->get('/me', static fn (#[CurrentUser] User $user): User => $user)->middleware(Authenticate::class);
    });
};
