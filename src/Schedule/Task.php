<?php

declare(strict_types=1);

namespace Ardesia\Schedule;

use Closure;
use DateTimeImmutable;
use DateTimeZone;

/** Something that runs at certain times. */
final class Task
{
    public private(set) Cron $cron;

    public private(set) ?DateTimeZone $timezone = null;

    /** Minutes after which an unfinished run no longer stops the next one; null lets them overlap. */
    public private(set) ?int $overlap = null;

    /** @var (Closure(): bool)|null */
    private ?Closure $condition = null;

    /** @param Closure|string|\Ardesia\Queue\Job $work a function, a command line or a job */
    public function __construct(public readonly string $name, public readonly Closure|string|\Ardesia\Queue\Job $work)
    {
        $this->cron = new Cron('* * * * *');
    }

    public function cron(string $expression): self
    {
        $this->cron = new Cron($expression);

        return $this;
    }

    public function everyMinute(): self
    {
        return $this->cron('* * * * *');
    }

    public function everyMinutes(int $minutes): self
    {
        return $this->cron("*/{$minutes} * * * *");
    }

    public function hourly(int $minute = 0): self
    {
        return $this->cron("{$minute} * * * *");
    }

    /** @param string $at as 13:30 */
    public function daily(string $at = '00:00'): self
    {
        return $this->cron(self::time($at).' * * *');
    }

    public function weekdays(string $at = '00:00'): self
    {
        return $this->cron(self::time($at).' * * 1-5');
    }

    public function weekly(Weekday $day = Weekday::Monday, string $at = '00:00'): self
    {
        return $this->cron(self::time($at)." * * {$day->value}");
    }

    public function monthly(int $day = 1, string $at = '00:00'): self
    {
        return $this->cron(self::time($at)." {$day} * *");
    }

    /** The times are in this timezone, and not in that of the application. */
    public function timezone(string $timezone): self
    {
        $this->timezone = new DateTimeZone($timezone);

        return $this;
    }

    /** @param int $minutes after which an unfinished run is considered dead */
    public function withoutOverlapping(int $minutes = 60): self
    {
        $this->overlap = $minutes;

        return $this;
    }

    /** @param Closure(): bool $condition */
    public function when(Closure $condition): self
    {
        $this->condition = $condition;

        return $this;
    }

    public function isDue(DateTimeImmutable $now): bool
    {
        return $this->cron->isDue($this->local($now)) && ($this->condition === null || ($this->condition)());
    }

    public function next(DateTimeImmutable $now): ?DateTimeImmutable
    {
        return $this->cron->next($this->local($now));
    }

    private function local(DateTimeImmutable $time): DateTimeImmutable
    {
        return $this->timezone === null ? $time : $time->setTimezone($this->timezone);
    }

    private static function time(string $at): string
    {
        [$hour, $minute] = [...explode(':', $at, 2), '0'];

        return ((int) $minute).' '.((int) $hour);
    }
}
