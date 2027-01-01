<?php

declare(strict_types=1);

namespace Ardesia\Mail;

use Ardesia\Support\Clock;
use LogicException;

/** Writes a message the way mail servers exchange it, using only ASCII. */
final class Mime
{
    public static function write(Message $message): string
    {
        $from = $message->from ?? throw new LogicException('The message has no sender: set MAIL_FROM.');
        $headers = [
            'Date' => Clock::now()->format(DATE_RFC2822),
            'Message-ID' => '<'.bin2hex(random_bytes(16)).strrchr($from->email, '@').'>',
            'From' => self::addresses([$from]),
            'To' => $message->to === [] ? 'undisclosed-recipients:;' : self::addresses($message->to),
        ];

        // The addresses in bcc are for the server only: they never appear here.
        $message->cc === [] || $headers['Cc'] = self::addresses($message->cc);
        $message->replyTo === null || $headers['Reply-To'] = self::addresses([$message->replyTo]);
        $headers['Subject'] = self::encode((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $message->subject));
        $headers['MIME-Version'] = '1.0';
        $lines = array_map(static fn (string $name, string $value): string => "{$name}: {$value}", array_keys($headers), $headers);

        return implode("\r\n", $lines)."\r\n".self::content($message);
    }

    private static function content(Message $message): string
    {
        $text = $message->text ?? ($message->html === null ? '' : self::toText($message->html));
        $content = self::text($text, 'plain');

        if ($message->html !== null) {
            $inline = array_values(array_filter($message->attachments, static fn (Attachment $file): bool => $file->id !== null));
            $html = self::text($message->html, 'html');
            $html = $inline === [] ? $html : self::multipart('related', [$html, ...array_map(self::attachment(...), $inline)]);
            $content = self::multipart('alternative', [$content, $html]);
        }

        $files = array_values(array_filter($message->attachments, static fn (Attachment $file): bool => $file->id === null || $message->html === null));

        return $files === [] ? $content : self::multipart('mixed', [$content, ...array_map(self::attachment(...), $files)]);
    }

    /** @param list<string> $parts */
    private static function multipart(string $kind, array $parts): string
    {
        $boundary = '=_'.bin2hex(random_bytes(16));

        return "Content-Type: multipart/{$kind}; boundary=\"{$boundary}\"\r\n\r\n--{$boundary}\r\n".implode("\r\n--{$boundary}\r\n", $parts)."\r\n--{$boundary}--\r\n";
    }

    private static function text(string $text, string $kind): string
    {
        $text = (string) preg_replace('/\r\n|\r|\n/', "\r\n", $text);

        return "Content-Type: text/{$kind}; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n".quoted_printable_encode($text);
    }

    private static function attachment(Attachment $file): string
    {
        $ascii = (string) preg_replace('/[^\w. -]/', '_', $file->name);
        $name = "filename=\"{$ascii}\"".($ascii === $file->name ? '' : ";\r\n filename*=UTF-8''".rawurlencode($file->name));

        return "Content-Type: {$file->type}\r\nContent-Transfer-Encoding: base64\r\n"
            .($file->id === null ? "Content-Disposition: attachment; {$name}" : "Content-ID: <{$file->id}>\r\nContent-Disposition: inline; {$name}")
            ."\r\n\r\n".rtrim(chunk_split(base64_encode($file->content)));
    }

    /** @param list<Address> $addresses */
    private static function addresses(array $addresses): string
    {
        return implode(",\r\n ", array_map(static function (Address $address): string {
            $name = preg_match('/[^\x20-\x7e]/', $address->name) === 1 ? self::encode($address->name) : '"'.addcslashes($address->name, '"\\').'"';

            return $address->name === '' ? $address->email : "{$name} <{$address->email}>";
        }, $addresses));
    }

    /** Text that is not ASCII, or too long for one line, becomes a series of encoded words. */
    private static function encode(string $text): string
    {
        if (preg_match('/[^\x20-\x7e]|=\?/', $text) !== 1 && strlen($text) < 60) {
            return $text;
        }

        $words = [];

        for ($start = 0; $start < strlen($text); $start += strlen($part)) {
            // Cut between two characters, never inside one.
            $part = mb_strcut($text, $start, 42, 'UTF-8');
            $words[] = '=?UTF-8?B?'.base64_encode($part).'?=';
        }

        return implode("\r\n ", $words);
    }

    private static function toText(string $html): string
    {
        $text = (string) preg_replace(['#<(style|script|head)\b.*?</\1>#is', '#<a\b[^>]*href="(https?://[^"]+)"[^>]*>(.*?)</a>#is', '#<br\s*/?>|</(p|div|h[1-6]|li|tr)>#i'], ['', '$2 ($1)', "\n"], $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace(['/[ \t]+/', '/ ?\n ?/', '/\n{3,}/'], [' ', "\n", "\n\n"], $text));
    }
}
