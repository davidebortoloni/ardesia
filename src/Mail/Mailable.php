<?php

declare(strict_types=1);

namespace Ardesia\Mail;

/** A kind of mail the application sends. Its constructor takes the data. */
interface Mailable
{
    public function message(): Message;
}
