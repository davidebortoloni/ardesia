<?php

declare(strict_types=1);

namespace Ardesia\Log;

use DateTimeImmutable;
use JsonSerializable;
use Throwable;

final readonly class LogRecord implements JsonSerializable
{
    /** @param array<string, mixed> $context */
    public function __construct(
        public Level $level,
        public string $message,
        public array $context,
        public DateTimeImmutable $time,
    ) {
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'time' => $this->time->format(DATE_RFC3339_EXTENDED),
            'level' => $this->level->value,
            'message' => $this->message,
            ...($this->context === [] ? [] : ['context' => array_map(self::readable(...), $this->context)]),
        ];
    }

    private static function readable(mixed $value): mixed
    {
        if (! $value instanceof Throwable) {
            return $value;
        }

        return [
            'class' => $value::class,
            'message' => $value->getMessage(),
            'at' => "{$value->getFile()}:{$value->getLine()}",
            'trace' => explode("\n", $value->getTraceAsString()),
            ...($value->getPrevious() === null ? [] : ['previous' => self::readable($value->getPrevious())]),
        ];
    }
}
