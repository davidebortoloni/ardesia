<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Ardesia\Support\Clock;
use Attribute;
use DateTimeInterface;

/** A date before another one, written as PHP does: now, +1 day, 2027-01-01. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Before implements Rule
{
    public function __construct(public string $date = 'now')
    {
    }

    public function check(mixed $value, Context $context): ?Failure
    {
        $limit = Clock::now()->modify($this->date);

        return $value instanceof DateTimeInterface && $value < $limit ? null : new Failure('before', ['date' => $limit->format('Y-m-d H:i')]);
    }
}
