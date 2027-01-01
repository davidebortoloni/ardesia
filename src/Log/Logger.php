<?php

declare(strict_types=1);

namespace Ardesia\Log;

use DateTimeImmutable;

final readonly class Logger
{
    public function __construct(private LogHandler $handler, private Level $minimum = Level::Debug)
    {
    }

    /** @param array<string, mixed> $context */
    public function log(Level $level, string $message, array $context = []): void
    {
        if ($this->minimum->includes($level)) {
            $this->handler->write(new LogRecord($level, $message, $context, new DateTimeImmutable()));
        }
    }

    /** @param array<string, mixed> $context */
    public function debug(string $message, array $context = []): void
    {
        $this->log(Level::Debug, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void
    {
        $this->log(Level::Info, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function warning(string $message, array $context = []): void
    {
        $this->log(Level::Warning, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function error(string $message, array $context = []): void
    {
        $this->log(Level::Error, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function critical(string $message, array $context = []): void
    {
        $this->log(Level::Critical, $message, $context);
    }
}
