<?php

declare(strict_types=1);

namespace Ardesia\Mail;

/** Takes a message, with its sender, where it has to go. */
interface Transport
{
    /** @throws MailException */
    public function send(Message $message): void;
}
