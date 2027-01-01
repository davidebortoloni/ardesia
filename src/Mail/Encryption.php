<?php

declare(strict_types=1);

namespace Ardesia\Mail;

enum Encryption: string
{
    /** Encrypted from the first byte, usually on port 465. */
    case Tls = 'tls';

    /** Encrypted after the greeting, usually on port 587. Without encryption nothing is sent. */
    case StartTls = 'starttls';

    /** Only for a server on the same computer. */
    case None = 'none';
}
