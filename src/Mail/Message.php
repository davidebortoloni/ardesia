<?php

declare(strict_types=1);

namespace Ardesia\Mail;

use Ardesia\View\View;

/** What to write and to whom. Every method returns a new message. */
final readonly class Message
{
    /**
     * @param list<Address> $to
     * @param list<Address> $cc
     * @param list<Address> $bcc
     * @param list<Attachment> $attachments
     */
    public function __construct(
        public string $subject,
        public ?string $text = null,
        public ?string $html = null,
        public array $to = [],
        public array $cc = [],
        public array $bcc = [],
        public ?Address $from = null,
        public ?Address $replyTo = null,
        public array $attachments = [],
        public ?View $view = null,
    ) {
    }

    public function text(string $text): self
    {
        return clone($this, ['text' => $text]);
    }

    /** Without a text, one is made from the HTML. */
    public function html(string $html): self
    {
        return clone($this, ['html' => $html]);
    }

    /** The HTML from a template: views/mails/welcome.chalk.php is mails.welcome. */
    public function view(string $view, mixed ...$data): self
    {
        return clone($this, ['view' => new View($view, ...$data)]);
    }

    public function to(string|Address ...$to): self
    {
        return clone($this, ['to' => [...$this->to, ...self::addresses($to)]]);
    }

    public function cc(string|Address ...$cc): self
    {
        return clone($this, ['cc' => [...$this->cc, ...self::addresses($cc)]]);
    }

    public function bcc(string|Address ...$bcc): self
    {
        return clone($this, ['bcc' => [...$this->bcc, ...self::addresses($bcc)]]);
    }

    public function from(string|Address $from): self
    {
        return clone($this, ['from' => self::addresses([$from])[0]]);
    }

    public function replyTo(string|Address $replyTo): self
    {
        return clone($this, ['replyTo' => self::addresses([$replyTo])[0]]);
    }

    public function attach(Attachment ...$attachments): self
    {
        return clone($this, ['attachments' => [...$this->attachments, ...array_values($attachments)]]);
    }

    /** @return list<string> every address that receives it, once */
    public function recipients(): array
    {
        return array_values(array_unique(array_map(static fn (Address $address): string => $address->email, [...$this->to, ...$this->cc, ...$this->bcc])));
    }

    /**
     * @param array<string|Address> $addresses
     *
     * @return list<Address>
     */
    private static function addresses(array $addresses): array
    {
        return array_map(static fn (string|Address $address): Address => is_string($address) ? Address::parse($address) : $address, array_values($addresses));
    }
}
