<?php

declare(strict_types=1);

namespace Ardesia\Mail;

/** Sends nothing and remembers everything, for tests. */
final class MemoryTransport implements Transport
{
    /** @var list<Message> */
    public private(set) array $sent = [];

    public function send(Message $message): void
    {
        $this->sent[] = $message;
    }
}
