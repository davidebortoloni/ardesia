<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Ardesia\Support\Clock;
use Attribute;
use DateTimeImmutable;
use DateTimeInterface;

/** A date stored and shown in this format, such as Y-m-d for a birthday. */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class DateFormat implements Cast
{
    public function __construct(public string $format)
    {
    }

    public function fromDatabase(mixed $value): mixed
    {
        return is_string($value) ? (DateTimeImmutable::createFromFormat('!'.$this->format, $value, Clock::utc()) ?: new DateTimeImmutable($value, Clock::utc())) : $value;
    }

    public function toDatabase(mixed $value): mixed
    {
        return $value instanceof DateTimeInterface ? $value->format($this->format) : $value;
    }
}
