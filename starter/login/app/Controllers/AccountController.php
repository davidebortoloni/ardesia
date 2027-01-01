<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use Ardesia\Auth\CurrentUser;
use Ardesia\View\View;

final readonly class AccountController
{
    public function show(#[CurrentUser] User $user): View
    {
        return new View('account', user: $user);
    }
}
