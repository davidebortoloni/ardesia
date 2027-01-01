<?php

declare(strict_types=1);

namespace Ardesia\Mail;

use Ardesia\Support\Clock;
use Ardesia\Support\Str;

/** Writes each message in a file that any mail program can open, while developing. */
final readonly class FileTransport implements Transport
{
    public function __construct(private string $directory)
    {
    }

    public function send(Message $message): void
    {
        is_dir($this->directory) || @mkdir($this->directory, 0755, true);
        $name = Clock::now()->format('Ymd-His-v').'-'.Str::limit(Str::slug($message->subject), 50, '').'.eml';

        if (file_put_contents("{$this->directory}/{$name}", Mime::write($message)) === false) {
            throw new MailException("The mail cannot be written in [{$this->directory}].");
        }
    }
}
