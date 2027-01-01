<?php

declare(strict_types=1);

namespace Ardesia\Support;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * The current time, in UTC and to the second. Tests can stop it.
 */
final class Clock
{
    private static ?DateTimeImmutable $frozen = null;

    private static ?DateTimeZone $utc = null;

    public static function now(): DateTimeImmutable
    {
        return self::$frozen ?? new DateTimeImmutable('@'.time())->setTimezone(self::utc());
    }

    public static function timestamp(): int
    {
        return self::$frozen?->getTimestamp() ?? time();
    }

    public static function in(int $seconds): DateTimeImmutable
    {
        return self::now()->modify(sprintf('%+d seconds', $seconds));
    }

    public static function utc(): DateTimeZone
    {
        return self::$utc ??= new DateTimeZone('UTC');
    }

    public static function toUtc(DateTimeInterface $time): DateTimeImmutable
    {
        $time = $time instanceof DateTimeImmutable ? $time : DateTimeImmutable::createFromInterface($time);

        return $time->getOffset() === 0 ? $time : $time->setTimezone(self::utc());
    }

    public static function freeze(DateTimeInterface|string $time = 'now'): DateTimeImmutable
    {
        $time = is_string($time) ? new DateTimeImmutable($time, self::utc()) : self::toUtc($time);

        return self::$frozen = $time->setTime((int) $time->format('H'), (int) $time->format('i'), (int) $time->format('s'));
    }

    /** Move the stopped clock, as in travel('+1 day') or travel(new DateInterval('PT1H')). */
    public static function travel(string|DateInterval $by): DateTimeImmutable
    {
        $now = self::now();

        return self::$frozen = is_string($by) ? $now->modify($by) : $now->add($by);
    }

    public static function unfreeze(): void
    {
        self::$frozen = null;
    }
}
