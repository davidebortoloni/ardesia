<?php

declare(strict_types=1);

use App\Models\User;
use Ardesia\Auth\AuthConfig;

return static fn (): AuthConfig => new AuthConfig(
    model: User::class,
    username: 'email',
    loginPath: '/login',
    rememberDays: 30,
);
