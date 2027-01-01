<?php

declare(strict_types=1);

namespace Ardesia\Mail;

use Ardesia\Container\Container;
use Ardesia\Container\Scoped;
use Ardesia\Queue\Queue;
use Ardesia\View\Views;

#[Scoped]
final readonly class Mailer
{
    public function __construct(private Transport $transport, private MailConfig $config, private Container $scope)
    {
    }

    public function send(Mailable|Message $mail, string|Address ...$to): void
    {
        $message = ($mail instanceof Mailable ? $mail->message() : $mail)->to(...array_values($to));

        if ($message->from === null && $this->config->from !== '') {
            $message = $message->from($this->config->from);
        }

        if ($message->view !== null) {
            $message = $message->html($this->scope->make(Views::class)->renderMail($message->view));
        }

        $this->transport->send($message);
    }

    /** Let a worker send it, so that the visitor does not wait for the mail server. */
    public function queue(Mailable $mail, string|Address ...$to): void
    {
        $this->scope->make(Queue::class)->push(new SendMail($mail, array_map(strval(...), array_values($to))));
    }
}
