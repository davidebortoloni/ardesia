<?php

declare(strict_types=1);

namespace Ardesia\Mail;

enum MailDriver: string
{
    case Smtp = 'smtp';

    /** Write the messages in storage/mail instead of sending them. */
    case File = 'file';
    case Memory = 'memory';
}
