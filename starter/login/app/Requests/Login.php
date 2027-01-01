<?php

declare(strict_types=1);

namespace App\Requests;

use Ardesia\Validation\Data;

final readonly class Login extends Data
{
    public function __construct(
        public string $email,
        public string $password,
        public bool $remember = false,
    ) {
    }
}
