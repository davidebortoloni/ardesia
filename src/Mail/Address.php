<?php

declare(strict_types=1);

namespace Ardesia\Mail;

use InvalidArgumentException;
use Stringable;

final readonly class Address implements Stringable
{
    public string $email;

    public string $name;

    public function __construct(string $email, string $name = '')
    {
        $at = strrpos($email, '@');
        $domain = $at === false ? '' : substr($email, $at + 1);

        // Names like "città.it" travel in their ASCII form.
        if (preg_match('/[^\x20-\x7e]/', $domain) === 1 && function_exists('idn_to_ascii')) {
            $email = substr($email, 0, (int) $at + 1).idn_to_ascii($domain);
        }

        $this->email = filter_var($email, FILTER_VALIDATE_EMAIL) ?: throw new InvalidArgumentException("[{$email}] is not an email address.");
        $this->name = trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $name));
    }

    /** Reads both anna@example.com and Anna <anna@example.com>. */
    public static function parse(string $text): self
    {
        return preg_match('/^\s*(.*?)\s*<([^<>]+)>\s*$/su', $text, $match) === 1 ? new self($match[2], trim($match[1], '"')) : new self(trim($text));
    }

    public function __toString(): string
    {
        return $this->name === '' ? $this->email : "{$this->name} <{$this->email}>";
    }
}
