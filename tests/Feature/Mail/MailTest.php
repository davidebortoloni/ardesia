<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Mail;

use Ardesia\Config\Env;
use Ardesia\Foundation\Application;
use Ardesia\Log\LogConfig;
use Ardesia\Mail\Address;
use Ardesia\Mail\Attachment;
use Ardesia\Mail\Encryption;
use Ardesia\Mail\Mailable;
use Ardesia\Mail\MailConfig;
use Ardesia\Mail\MailDriver;
use Ardesia\Mail\Mailer;
use Ardesia\Mail\MailException;
use Ardesia\Mail\MemoryTransport;
use Ardesia\Mail\Message;
use Ardesia\Mail\Mime;
use Ardesia\Mail\SmtpTransport;
use Ardesia\Mail\Transport;
use Ardesia\Queue\MemoryStore;
use Ardesia\Queue\Queued;
use Ardesia\Queue\QueueConfig;
use Ardesia\Queue\QueueDriver;
use Ardesia\Queue\QueueStore;
use Ardesia\Queue\Worker;
use Ardesia\Tests\Support\BackgroundServer;
use Ardesia\Tests\Support\TemporaryFolder;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MailTest extends TestCase
{
    #[Test]
    public function a_message_is_written_in_ascii(): void
    {
        $mime = Mime::write(new Message('Città e perché: '.str_repeat('àèìòù ', 15), "Ciao\n.\nè ora")
            ->html('<p>Ciao</p><img src="cid:logo">')
            ->from(new Address('shop@example.test', 'Caffè "Roma"'))
            ->to('Anna <anna@example.test>', 'bruno@example.test')
            ->bcc('secret@example.test')
            ->attach(new Attachment('fattura è.pdf', str_repeat('x', 200), 'application/pdf'), new Attachment('logo.png', 'png', 'image/png', 'logo')));

        self::assertSame(0, preg_match('/[^\x20-\x7e\r\n]/', $mime));
        self::assertSame(0, preg_match('/(?<!\r)\n/', $mime));
        self::assertLessThanOrEqual(100, max(array_map(strlen(...), explode("\r\n", $mime))));
        self::assertStringNotContainsString('secret@example.test', $mime);
        $headers = iconv_mime_decode_headers((string) strstr($mime, "\r\n\r\n", true), 0, 'UTF-8');
        self::assertSame('Città e perché: '.rtrim(str_repeat('àèìòù ', 15)), rtrim($headers['Subject']));
        self::assertSame('Caffè "Roma" <shop@example.test>', $headers['From']);
        self::assertMatchesRegularExpression('#multipart/mixed.*multipart/alternative.*text/plain.*multipart/related.*text/html.*Content-ID: <logo>.*application/pdf#s', $mime);
        self::assertStringContainsString("filename*=UTF-8''fattura%20%C3%A8.pdf", $mime);
    }

    #[Test]
    public function the_text_comes_from_the_html(): void
    {
        $mime = Mime::write(new Message('Hi', html: '<style>p{}</style><h1>Hello</h1><p>Read <a href="https://a.test/x">this</a> &amp; that</p>')->from('a@example.test'));

        self::assertStringContainsString("Hello\r\nRead this (https://a.test/x) & that", $mime);
    }

    #[Test]
    #[TestWith(['anna'])]
    #[TestWith(["anna@example.test\r\nBcc: x@example.test"])]
    #[TestWith(['a b@example.test'])]
    #[TestWith(['<>'])]
    public function wrong_addresses_are_refused(string $address): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Address($address);
    }

    #[Test]
    public function line_breaks_cannot_add_headers(): void
    {
        $mime = Mime::write(new Message("Hi\r\nBcc: x@example.test", 'x')->from(new Address('a@example.test', "A\r\nBcc: y@example.test")));

        self::assertSame(0, preg_match('/^Bcc:/m', $mime));
    }

    #[Test]
    #[TestWith([Encryption::None])]
    #[TestWith([Encryption::StartTls])]
    public function it_speaks_with_a_mail_server(Encryption $encryption): void
    {
        $folder = new TemporaryFolder();
        $certificate = $this->certificate($folder->path.'/server.pem');
        $server = new BackgroundServer([PHP_BINARY, __DIR__.'/../../Support/smtp-server.php', '{port}', $folder->path.'/log', $certificate]);

        try {
            $transport = new SmtpTransport(new MailConfig(MailDriver::Smtp, host: 'localhost', port: $server->port, encryption: $encryption, username: 'anna', password: 'secret', authorities: $certificate));
            $message = new Message('Hi', "One\n.hidden\n.")->from('shop@example.test')->to('anna@example.test', 'bruno@example.test')->bcc('anna@example.test');
            $transport->send($message);
            $transport->send($message->to('carla@example.test'));
            $log = (string) file_get_contents($folder->path.'/log');

            self::assertSame($encryption === Encryption::StartTls ? 1 : 0, substr_count($log, 'STARTTLS'));
            self::assertSame(1, substr_count($log, 'AUTH PLAIN '.base64_encode("\0anna\0secret")));
            self::assertSame(2, substr_count($log, 'MAIL FROM:<shop@example.test>'));
            self::assertSame(5, substr_count($log, 'RCPT TO:'));
            self::assertStringContainsString("One\r\n..hidden\r\n..\r\n.\r\n", $log);

            try {
                $transport->send($message->to('nobody@example.test'));
                self::fail('Nothing was thrown.');
            } catch (MailException $exception) {
                self::assertSame('The mail server refused RCPT TO: 550 no such user', str_replace('refused RCPT:', 'refused RCPT TO:', $exception->getMessage()));
            }

            $transport->send($message);
        } finally {
            $server->stop();
            $folder->delete();
        }
    }

    #[Test]
    public function a_password_never_travels_in_the_clear(): void
    {
        $folder = new TemporaryFolder();
        $server = new BackgroundServer([PHP_BINARY, __DIR__.'/../../Support/smtp-server.php', '{port}', $folder->path.'/log']);

        try {
            new SmtpTransport(new MailConfig(MailDriver::Smtp, host: '127.0.0.2', port: $server->port, encryption: Encryption::None, username: 'a', password: 'b'))
                ->send(new Message('Hi', 'x')->from('a@example.test')->to('b@example.test'));
            self::fail('Nothing was thrown.');
        } catch (MailException $exception) {
            self::assertStringNotContainsString('AUTH', (string) @file_get_contents($folder->path.'/log'));
        } finally {
            $server->stop();
            $folder->delete();
        }
    }

    #[Test]
    public function mail_waits_in_the_queue(): void
    {
        $app = Application::configure(__DIR__)
            ->env(new Env(['DB_DRIVER' => 'sqlite', 'DB_DATABASE' => ':memory:']))
            ->config(new LogConfig('php://memory'), new MailConfig(MailDriver::Memory, 'Shop <shop@example.test>'), new QueueConfig(QueueDriver::Memory))
            ->create();
        $app->container->scope()->make(Mailer::class)->queue(new Welcome('Anna'), 'Anna <anna@example.test>');
        $outbox = $app->container->make(Transport::class);
        $store = $app->container->make(QueueStore::class);
        assert($outbox instanceof MemoryTransport && $store instanceof MemoryStore);

        self::assertSame([], $outbox->sent);
        self::assertSame(1, $store->size('mail'));
        self::assertTrue($app->container->make(Worker::class)->workOnce(['mail']));
        self::assertSame(['Welcome, Anna', 'Shop', ['anna@example.test']], [$outbox->sent[0]->subject, $outbox->sent[0]->from?->name, $outbox->sent[0]->recipients()]);
    }

    private function certificate(string $path): string
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        assert($key !== false);
        $request = openssl_csr_new(['commonName' => 'localhost'], $key);
        assert($request instanceof \OpenSSLCertificateSigningRequest);
        $certificate = openssl_csr_sign($request, null, $key, 1);
        assert($certificate !== false);
        openssl_x509_export($certificate, $public);
        openssl_pkey_export($key, $private);
        file_put_contents($path, $public.$private);

        return $path;
    }
}

#[Queued(queue: 'mail')]
final readonly class Welcome implements Mailable
{
    public function __construct(public string $name)
    {
    }

    public function message(): Message
    {
        return new Message("Welcome, {$this->name}", 'Hello!');
    }
}
