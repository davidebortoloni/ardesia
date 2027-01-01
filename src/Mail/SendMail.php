<?php

declare(strict_types=1);

namespace Ardesia\Mail;

use Ardesia\Queue\Job;
use Ardesia\Queue\Wrapper;

/** The job behind Mailer::queue(). */
final readonly class SendMail implements Job, Wrapper
{
    /** @param list<string> $to */
    public function __construct(public Mailable $mail, public array $to)
    {
    }

    public function handle(Mailer $mailer): void
    {
        $mailer->send($this->mail, ...$this->to);
    }

    public function wrapped(): string
    {
        return $this->mail::class;
    }
}
