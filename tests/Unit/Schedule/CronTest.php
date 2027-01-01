<?php

declare(strict_types=1);

namespace Ardesia\Tests\Unit\Schedule;

use Ardesia\Schedule\Cron;
use Ardesia\Schedule\Schedule;
use Ardesia\Schedule\Weekday;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CronTest extends TestCase
{
    #[Test]
    #[TestWith(['* * * * *', '2027-01-01 10:00', '2027-01-01 10:01'])]
    #[TestWith(['*/15 9-17 * * MON-FRI', '2027-01-01 17:50', '2027-01-04 09:00'])]
    #[TestWith(['5,35 * * * *', '2027-01-01 10:05', '2027-01-01 10:35'])]
    #[TestWith(['10/20 * * * *', '2027-01-01 10:31', '2027-01-01 10:50'])]
    #[TestWith(['0 0 29 2 *', '2027-01-01 00:00', '2028-02-29 00:00'])]
    #[TestWith(['0 12 * * 7', '2027-01-01 00:00', '2027-01-03 12:00'])]
    #[TestWith(['0 0 13 * 5', '2027-01-02 00:00', '2027-01-08 00:00'])]
    #[TestWith(['0 0 1 jan,jul *', '2027-01-01 00:00', '2027-07-01 00:00'])]
    public function it_finds_the_next_time(string $expression, string $after, string $next): void
    {
        $cron = new Cron($expression);

        self::assertSame($next, $cron->next(new DateTimeImmutable($after))?->format('Y-m-d H:i'));
        self::assertTrue($cron->isDue(new DateTimeImmutable($next)));
    }

    #[Test]
    public function a_date_that_never_comes_has_no_next_time(): void
    {
        self::assertNull(new Cron('0 0 30 2 *')->next(new DateTimeImmutable('2027-01-01')));
    }

    #[Test]
    public function an_hour_that_does_not_exist_is_skipped(): void
    {
        $rome = new DateTimeZone('Europe/Rome');

        self::assertSame('2027-03-29 02:30', new Cron('30 2 * * *')->next(new DateTimeImmutable('2027-03-27 03:00', $rome))?->format('Y-m-d H:i'));
    }

    #[Test]
    #[TestWith(['* * * *'])]
    #[TestWith(['60 * * * *'])]
    #[TestWith(['* * 0 * *'])]
    #[TestWith(['*/0 * * * *'])]
    #[TestWith(['a * * * *'])]
    #[TestWith(['5-1 * * * *'])]
    public function nonsense_is_refused(string $expression): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Cron($expression);
    }

    #[Test]
    public function tasks_read_like_sentences(): void
    {
        $schedule = new Schedule();

        self::assertSame('30 13 * * *', $schedule->command('a')->daily('13:30')->cron->expression);
        self::assertSame('0 9 * * 5', $schedule->command('b')->weekly(Weekday::Friday, '09:00')->cron->expression);
        self::assertSame('*/5 * * * *', $schedule->command('c')->everyMinutes(5)->cron->expression);
        $task = $schedule->command('d')->daily('08:00')->timezone('Europe/Rome');
        self::assertTrue($task->isDue(new DateTimeImmutable('2027-01-01 07:00 UTC')));
        self::assertFalse($task->isDue(new DateTimeImmutable('2027-01-01 08:00 UTC')));
        self::assertFalse($schedule->command('e')->when(fn (): bool => false)->isDue(new DateTimeImmutable()));
    }
}
