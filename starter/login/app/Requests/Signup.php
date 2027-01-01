<?php

declare(strict_types=1);

namespace App\Requests;

use Ardesia\Validation\Data;
use Ardesia\Validation\Email;
use Ardesia\Validation\Length;
use Ardesia\Validation\Password;
use Ardesia\Validation\Unique;

final readonly class Signup extends Data
{
    public function __construct(
        #[Length(min: 1, max: 255)]
        public string $name,
        #[Email, Length(max: 255), Unique('users', 'email')]
        public string $email,
        #[Password]
        public string $password,
    ) {
    }
}
