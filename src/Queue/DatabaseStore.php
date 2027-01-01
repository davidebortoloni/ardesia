<?php

declare(strict_types=1);

namespace Ardesia\Queue;

use Ardesia\Database\Database;
use Ardesia\Database\Query\Builder;
use Ardesia\Database\Query\Lock;
use Ardesia\Support\Clock;

/**
 * Jobs in a table: nothing else to install, and a job is stored together with
 * the data it is about, or not at all.
 */
final readonly class DatabaseStore implements QueueStore
{
    public function __construct(private Database $database, private string $table = 'jobs')
    {
    }

    public function push(string $queue, string $payload, int $delay = 0): void
    {
        $now = Clock::timestamp();
        $this->table()->insert(['queue' => $queue, 'payload' => $payload, 'attempts' => 0, 'available_at' => $now + $delay, 'created_at' => $now]);
    }

    public function reserve(array $queues, int $seconds): ?ReservedJob
    {
        foreach ($queues as $queue) {
            $job = $this->database->transaction(function () use ($queue, $seconds): ?ReservedJob {
                // Two workers never wait for each other: each one skips the rows the other has locked.
                $row = $this->table()
                    ->where('queue', $queue)
                    ->where('available_at', '<=', Clock::timestamp())
                    ->orderBy('available_at')
                    ->orderBy('id')
                    ->lock(Lock::SkipLocked)
                    ->first();

                if ($row === null) {
                    return null;
                }

                ['id' => $id, 'payload' => $payload, 'attempts' => $attempts] = $row;
                $job = new ReservedJob(is_numeric($id) ? (int) $id : 0, $queue, is_string($payload) ? $payload : '', (is_numeric($attempts) ? (int) $attempts : 0) + 1);

                // Where rows cannot be locked, the number of attempts tells who came first.
                $taken = $this->table()
                    ->where('id', $job->id)
                    ->where('attempts', $job->attempt - 1)
                    ->update(['attempts' => $job->attempt, 'available_at' => Clock::timestamp() + $seconds]);

                return $taken === 1 ? $job : null;
            }, 3);

            if ($job !== null) {
                return $job;
            }
        }

        return null;
    }

    public function extend(ReservedJob $job, int $seconds): void
    {
        $this->release($job, $seconds);
    }

    public function release(ReservedJob $job, int $delay): void
    {
        $this->row($job)->update(['available_at' => Clock::timestamp() + $delay]);
    }

    public function delete(ReservedJob $job): void
    {
        $this->row($job)->delete();
    }

    public function size(string $queue = 'default'): int
    {
        return $this->table()->where('queue', $queue)->count();
    }

    /**
     * Only as long as the job is still ours: after its time has passed,
     * another worker may have taken it.
     *
     * @return Builder<array<string, mixed>>
     */
    private function row(ReservedJob $job): Builder
    {
        return $this->table()->where('id', $job->id)->where('attempts', $job->attempt);
    }

    /** @return Builder<array<string, mixed>> */
    private function table(): Builder
    {
        return $this->database->table($this->table);
    }
}
