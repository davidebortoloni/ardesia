<?php

declare(strict_types=1);

namespace Ardesia\Schedule;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * A cron expression: minute, hour, day of the month, month, day of the week.
 */
final readonly class Cron
{
    private const array MONTHS = ['JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'JUN' => 6, 'JUL' => 7, 'AUG' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12];

    private const array DAYS = ['SUN' => 0, 'MON' => 1, 'TUE' => 2, 'WED' => 3, 'THU' => 4, 'FRI' => 5, 'SAT' => 6];

    /** @var array<int, true> */
    private array $minutes;

    /** @var array<int, true> */
    private array $hours;

    /** @var array<int, true> */
    private array $days;

    /** @var array<int, true> */
    private array $months;

    /** @var array<int, true> */
    private array $weekdays;

    /** With both days given, either one is enough: that is how cron has always worked. */
    private bool $isEitherDay;

    public function __construct(public string $expression)
    {
        $parts = preg_split('/\s+/', trim($expression)) ?: [];

        if (count($parts) !== 5) {
            throw new InvalidArgumentException("[{$expression}] is not a cron expression: it needs five parts.");
        }

        $this->minutes = $this->values($parts[0], 0, 59);
        $this->hours = $this->values($parts[1], 0, 23);
        $this->days = $this->values($parts[2], 1, 31);
        $this->months = $this->values($parts[3], 1, 12, self::MONTHS);
        $weekdays = $this->values($parts[4], 0, 7, self::DAYS);
        $this->weekdays = isset($weekdays[7]) ? $weekdays + [0 => true] : $weekdays;
        $this->isEitherDay = $parts[2][0] !== '*' && $parts[4][0] !== '*';
    }

    public function isDue(DateTimeImmutable $at): bool
    {
        return isset($this->minutes[(int) $at->format('i')], $this->hours[(int) $at->format('G')]) && $this->isDay($at);
    }

    /** The next time it is due, or null if it never is, like the 30th of February. */
    public function next(DateTimeImmutable $after): ?DateTimeImmutable
    {
        $day = $after->setTime(0, 0);

        // Eight years reach the next leap day from any year.
        for ($count = 0; $count < 366 * 8; $count++, $day = $day->modify('+1 day')) {
            if (! $this->isDay($day)) {
                continue;
            }

            for ($hour = 0; $hour < 24; $hour++) {
                for ($minute = 0; isset($this->hours[$hour]) && $minute < 60; $minute++) {
                    $time = isset($this->minutes[$minute]) ? $day->setTime($hour, $minute) : null;

                    // Asking again skips the hour that does not exist when the clocks change.
                    if ($time !== null && $time > $after && $this->isDue($time)) {
                        return $time;
                    }
                }
            }
        }

        return null;
    }

    private function isDay(DateTimeImmutable $at): bool
    {
        $day = isset($this->days[(int) $at->format('j')]);
        $weekday = isset($this->weekdays[(int) $at->format('w')]);

        return isset($this->months[(int) $at->format('n')]) && ($this->isEitherDay ? $day || $weekday : $day && $weekday);
    }

    /**
     * @param array<string, int> $names
     *
     * @return array<int, true>
     */
    private function values(string $part, int $min, int $max, array $names = []): array
    {
        $values = [];

        foreach (explode(',', strtoupper($part)) as $item) {
            if (preg_match('#^(\*|(\w+)(?:-(\w+))?)(?:/(\d+))?$#D', $item, $match, PREG_UNMATCHED_AS_NULL) !== 1) {
                throw new InvalidArgumentException("[{$this->expression}] is not a cron expression: [{$part}] cannot be read.");
            }

            $step = (int) ($match[4] ?? 1);
            $from = $match[2] === null ? $min : $this->number($match[2], $names);
            $to = match (true) {
                $match[3] !== null => $this->number($match[3], $names),
                $match[2] === null, $match[4] !== null => $max,
                default => $from,
            };

            if ($step < 1 || $from < $min || $to > $max || $from > $to) {
                throw new InvalidArgumentException("[{$this->expression}] is not a cron expression: [{$part}] is out of range.");
            }

            foreach (range($from, $to, $step) as $value) {
                $values[$value] = true;
            }
        }

        return $values;
    }

    /** @param array<string, int> $names */
    private function number(string $text, array $names): int
    {
        return $names[$text] ?? (ctype_digit($text) ? (int) $text : throw new InvalidArgumentException("[{$this->expression}] is not a cron expression: [{$text}] is not a number."));
    }
}
