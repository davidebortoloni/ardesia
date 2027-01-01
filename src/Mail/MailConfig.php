<?php

declare(strict_types=1);

namespace Ardesia\Mail;

use Ardesia\Config\Env;
use SensitiveParameter;

final readonly class MailConfig
{
    public function __construct(
        public MailDriver $driver = MailDriver::File,
        /** The sender of the messages that do not say one, as Shop <shop@example.com>. */
        public string $from = '',
        public string $host = '127.0.0.1',
        public int $port = 587,
        public Encryption $encryption = Encryption::StartTls,
        public string $username = '',
        #[SensitiveParameter]
        public string $password = '',
        /** The certificates to trust, for a server with a certificate of its own. */
        public ?string $authorities = null,
    ) {
    }

    public static function fromEnv(Env $env): self
    {
        $port = $env->int('MAIL_PORT', 587);

        return new self(
            $env->enum('MAIL_DRIVER', MailDriver::File),
            $env->string('MAIL_FROM', ''),
            $env->string('MAIL_HOST', '127.0.0.1'),
            $port,
            $env->enum('MAIL_ENCRYPTION', $port === 465 ? Encryption::Tls : Encryption::StartTls),
            $env->string('MAIL_USERNAME', ''),
            $env->string('MAIL_PASSWORD', ''),
            $env->string('MAIL_AUTHORITIES', '') ?: null,
        );
    }
}
