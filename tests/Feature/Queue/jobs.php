<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Queue;

use Ardesia\Database\Database;
use Ardesia\Models\Model;
use Ardesia\Queue\Job;
use Ardesia\Queue\Queued;
use DateTimeImmutable;
use RuntimeException;

enum Size: string
{
    case Small = 's';
    case Large = 'l';
}

final class Parcel extends Model
{
    public int $id;

    public string $label;
}

final class Journal
{
    /** @var list<string> */
    public static array $lines = [];
}

final readonly class Address
{
    public function __construct(public string $city)
    {
    }
}

final readonly class Ship implements Job
{
    /** @param list<string> $notes */
    public function __construct(
        public Parcel $parcel,
        public Size $size,
        private DateTimeImmutable $when,
        protected ?Address $address = null,
        public array $notes = [],
    ) {
    }

    public function handle(Database $database): void
    {
        Journal::$lines[] = "{$this->parcel->label} {$this->size->name} {$this->when->format('Y-m-d H:i:s.u e')} {$this->address?->city} ".implode('+', $this->notes);
    }
}

#[Queued(queue: 'mail', tries: 2, backoff: [5, 50])]
final readonly class Fail implements Job
{
    public function __construct(public string $reason)
    {
    }

    public function handle(): void
    {
        throw new RuntimeException($this->reason);
    }
}

#[Queued(timeout: 1, tries: 1)]
final readonly class Hang implements Job
{
    public function handle(): void
    {
        $end = microtime(true) + 3;

        while (microtime(true) < $end) {
            usleep(10_000);
        }
    }
}

final readonly class ParcelShipped
{
    public function __construct(public Parcel $parcel, public int $days = 1)
    {
    }
}

final readonly class WriteDown
{
    public function handle(ParcelShipped $event, Database $database): void
    {
        Journal::$lines[] = "now {$event->parcel->label}";
    }
}

#[Queued(queue: 'mail')]
final readonly class WriteLater
{
    public function handle(ParcelShipped $event): void
    {
        Journal::$lines[] = "later {$event->parcel->label} {$event->days}";
    }
}
