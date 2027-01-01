<?php

declare(strict_types=1);

namespace Ardesia\Mail;

/**
 * Talks to a mail server. The connection stays open, so a worker that sends
 * many messages greets the server only once.
 */
final class SmtpTransport implements Transport
{
    /** Seconds after which an idle connection is opened again instead of trusted. */
    private const int IDLE = 30;

    /** @var resource|null */
    private mixed $socket = null;

    private int $lastUsed = 0;

    public function __construct(private readonly MailConfig $config)
    {
    }

    public function __destruct()
    {
        $this->close();
    }

    public function send(Message $message): void
    {
        $recipients = $message->recipients();

        if ($message->from === null || $recipients === []) {
            throw new MailException('The message needs a sender and somebody to receive it.');
        }

        $content = Mime::write($message);

        try {
            $this->open();
            $this->command("MAIL FROM:<{$message->from->email}>", 250);

            foreach ($recipients as $recipient) {
                $this->command("RCPT TO:<{$recipient}>", 250, 251);
            }

            $this->command('DATA', 354);
            // A line with a single dot ends the message, so every dot at the start of a line is doubled.
            $this->command(preg_replace('/^\./m', '..', rtrim($content, "\r\n"))."\r\n.", 250);
            $this->lastUsed = time();
        } catch (MailException $exception) {
            $this->close();

            throw $exception;
        }
    }

    private function open(): void
    {
        if ($this->socket !== null && time() - $this->lastUsed < self::IDLE) {
            return;
        }

        $this->close();
        $address = ($this->config->encryption === Encryption::Tls ? 'tls' : 'tcp')."://{$this->config->host}:{$this->config->port}";
        $context = stream_context_create(['ssl' => [
            'peer_name' => $this->config->host,
            'verify_peer' => true,
            'verify_peer_name' => true,
            ...($this->config->authorities === null ? [] : ['cafile' => $this->config->authorities]),
        ]]);
        $socket = @stream_socket_client($address, $code, $error, 10, context: $context);
        $this->socket = $socket === false ? throw new MailException("No answer from the mail server {$this->config->host}:{$this->config->port}. {$error}") : $socket;
        stream_set_timeout($this->socket, 30);
        $this->expect('the greeting', 220);
        $abilities = $this->greet();

        if ($this->config->encryption === Encryption::StartTls) {
            $this->command('STARTTLS', 220);

            if (@stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT) !== true) {
                throw new MailException('The connection to the mail server cannot be encrypted.');
            }

            // What was said before the encryption could have been changed on the way: ask again.
            $abilities = $this->greet();
        }

        if ($this->config->username !== '') {
            $this->logIn($abilities);
        }
    }

    /** @return string what the server can do */
    private function greet(): string
    {
        return strtoupper($this->command('EHLO '.(gethostname() ?: 'localhost'), 250));
    }

    private function logIn(string $abilities): void
    {
        if ($this->config->encryption === Encryption::None && ! in_array($this->config->host, ['127.0.0.1', '::1', 'localhost'], true)) {
            throw new MailException('A password cannot travel without encryption: set MAIL_ENCRYPTION.');
        }

        if (preg_match('/^250[ -]AUTH .*\bPLAIN\b/m', $abilities) === 1) {
            $this->command('AUTH PLAIN '.base64_encode("\0{$this->config->username}\0{$this->config->password}"), 235);
        } else {
            $this->command('AUTH LOGIN', 334);
            $this->command(base64_encode($this->config->username), 334);
            $this->command(base64_encode($this->config->password), 235);
        }
    }

    private function command(string $line, int ...$expected): string
    {
        $data = "{$line}\r\n";

        while ($data !== '') {
            $sent = $this->socket === null ? false : @fwrite($this->socket, $data);

            if ($sent === false || $sent === 0) {
                throw new MailException('The mail server closed the connection.');
            }

            $data = substr($data, $sent);
        }

        // Errors name the command only: the rest could be a password.
        return $this->expect((string) strtok($line, ' :'), ...$expected);
    }

    private function expect(string $what, int ...$expected): string
    {
        $answer = '';

        do {
            $line = $this->socket === null ? false : fgets($this->socket, 1024);

            if ($line === false) {
                throw new MailException('The mail server stopped answering.');
            }

            $answer .= $line;
        } while (($line[3] ?? '') === '-');

        if (! in_array((int) substr($line, 0, 3), $expected, true)) {
            $what = strlen($what) > 10 && ! str_contains($what, ' ') ? 'the login' : $what;

            throw new MailException("The mail server refused {$what}: ".trim($answer));
        }

        return $answer;
    }

    private function close(): void
    {
        if ($this->socket !== null) {
            @fwrite($this->socket, "QUIT\r\n");
            @fclose($this->socket);
            $this->socket = null;
        }
    }
}
