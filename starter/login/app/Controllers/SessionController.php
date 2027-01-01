<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Requests\Login;
use Ardesia\Auth\Auth;
use Ardesia\Auth\Authenticate;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Ardesia\Session\Session;
use Ardesia\Validation\ValidationException;
use Ardesia\View\View;

final readonly class SessionController
{
    public function show(): View
    {
        return new View('auth.login');
    }

    public function store(Login $data, Auth $auth, Session $session, Request $request): Response
    {
        if (! $auth->attempt($data->email, $data->password, $request->ip, $data->remember)) {
            throw ValidationException::field('email', 'The address or the password is wrong.');
        }

        // Back to the page that asked for the login.
        $page = $session->pull(Authenticate::INTENDED);

        return Response::redirect(is_string($page) ? $page : '/account');
    }

    public function destroy(Auth $auth): Response
    {
        $auth->logout();

        return Response::redirect('/');
    }
}
