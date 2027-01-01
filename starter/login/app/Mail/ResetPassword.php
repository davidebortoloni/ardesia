<?php

declare(strict_types=1);

namespace App\Mail;

use Ardesia\Mail\Mailable;
use Ardesia\Mail\Message;

final readonly class ResetPassword implements Mailable
{
    public function __construct(public string $name, public string $token)
    {
    }

    public function message(): Message
    {
        return new Message('Choose a new password')->view('mails.reset-password', name: $this->name, token: $this->token);
    }
}
