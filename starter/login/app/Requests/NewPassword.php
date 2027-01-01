<?php

declare(strict_types=1);

namespace App\Requests;

use Ardesia\Validation\Data;
use Ardesia\Validation\Password;

final readonly class NewPassword extends Data
{
    public function __construct(
        #[Password]
        public string $password,
    ) {
    }
}
