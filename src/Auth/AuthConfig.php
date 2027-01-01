<?php

declare(strict_types=1);

namespace Ardesia\Auth;

use Ardesia\Models\Model;

final readonly class AuthConfig
{
    /** @param class-string<Model&Authenticatable> $model */
    public function __construct(
        public string $model,
        /** The column people write to log in. */
        public string $username = 'email',
        /** Where to send visitors who have to log in. */
        public string $loginPath = '/login',
        /** Days a login lasts when "remember me" is chosen. */
        public int $rememberDays = 30,
    ) {
    }
}
