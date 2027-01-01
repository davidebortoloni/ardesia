<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Requests\Signup;
use Ardesia\Auth\Auth;
use Ardesia\Http\Response;
use Ardesia\View\View;

final readonly class SignupController
{
    public function show(): View
    {
        return new View('auth.signup');
    }

    public function store(Signup $data, Auth $auth): Response
    {
        $auth->login(User::create(...$data->toArray()));

        return Response::redirect('/account');
    }
}
