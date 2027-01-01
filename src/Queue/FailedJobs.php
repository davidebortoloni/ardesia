<?php

declare(strict_types=1);

namespace Ardesia\Queue;

use Ardesia\Database\Database;
use Ardesia\Database\Query\Builder;
use Ardesia\Support\Clock;
use Throwable;

/** The jobs that failed for good, kept to look at them and to try again. */
final readonly class FailedJobs
{
    public function __construct(private Database $database, private QueueStore $store, private string $table = 'failed_jobs')
    {
    }

    public function add(ReservedJob $job, Throwable $exception): void
    {
        $this->table()->insert([
            'queue' => $job->queue,
            'payload' => $job->payload,
            'error' => mb_substr($exception::class.': '.$exception->getMessage()."\n".$exception->getTraceAsString(), 0, 10_000),
            'failed_at' => Clock::now(),
        ]);
    }

    /** @return list<array<string, mixed>> newest first */
    public function all(): array
    {
        return array_values($this->table()->orderByDesc('id')->get()->all());
    }

    /** @param list<int> $ids empty for all of them */
    public function retry(array $ids = []): int
    {
        return $this->database->transaction(function () use ($ids): int {
            $query = $this->table();
            $ids === [] || $query->whereIn('id', $ids);
            $rows = $query->get()->all();

            foreach ($rows as ['id' => $id, 'queue' => $queue, 'payload' => $payload]) {
                $this->store->push(is_string($queue) ? $queue : 'default', is_string($payload) ? $payload : '');
                $this->table()->where('id', $id)->delete();
            }

            return count($rows);
        });
    }

    public function forget(): int
    {
        return $this->table()->delete();
    }

    /** @return Builder<array<string, mixed>> */
    private function table(): Builder
    {
        return $this->database->table($this->table);
    }
}
