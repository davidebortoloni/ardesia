<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Mail\ResetPassword;
use App\Models\User;
use App\Requests\NewPassword;
use Ardesia\Auth\Auth;
use Ardesia\Auth\MailTokens;
use Ardesia\Http\HttpException;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Ardesia\Mail\Mailer;
use Ardesia\Session\Session;
use Ardesia\View\View;

/** A new password for who forgot the old one: a link by mail, good for an hour and for one time. */
final readonly class PasswordController
{
    private const string PURPOSE = 'password';

    public function __construct(private MailTokens $tokens)
    {
    }

    public function ask(Session $session): View
    {
        return new View('auth.forgot-password', isSent: $session->get('sent') === true);
    }

    public function send(Request $request, Mailer $mailer, Session $session): Response
    {
        $user = User::query()->where('email', $request->input->string('email', ''))->first();

        if ($user !== null) {
            $mailer->queue(new ResetPassword($user->name, $this->tokens->create($user, self::PURPOSE)), $user->email);
        }

        // The same answer in both cases: the page must not tell who has an account.
        $session->flash('sent', true);

        return Response::redirect('/forgot-password');
    }

    public function choose(string $token): View
    {
        $this->owner($token);

        return new View('auth.reset-password', token: $token);
    }

    public function save(string $token, NewPassword $data, Auth $auth): Response
    {
        $user = $this->owner($token);
        $user->update(password: $data->password);
        $auth->login($user);

        return Response::redirect('/account');
    }

    private function owner(string $token): User
    {
        $user = $this->tokens->user($token, self::PURPOSE);

        return $user instanceof User ? $user : throw new HttpException(410, 'This link is no longer good. Ask for a new one.');
    }
}
