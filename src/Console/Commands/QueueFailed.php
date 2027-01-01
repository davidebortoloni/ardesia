<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\Output;
use Ardesia\Queue\FailedJobs;

#[Command('queue:failed', 'List the jobs that failed')]
final readonly class QueueFailed
{
    public function __invoke(FailedJobs $failed, Output $output): void
    {
        $rows = array_map(static function (array $row): array {
            $payload = json_decode(is_string($row['payload']) ? $row['payload'] : '', true);

            return [
                is_scalar($row['id']) ? (string) $row['id'] : '',
                is_array($payload) && is_string($payload['job'] ?? null) ? $payload['job'] : 'unknown',
                is_string($row['error']) ? mb_substr((string) strtok($row['error'], "\n"), 0, 100) : '',
                is_string($row['failed_at']) ? $row['failed_at'] : '',
            ];
        }, $failed->all());

        $rows === [] ? $output->success('No job has failed.') : $output->table(['Id', 'Job', 'Error', 'When'], $rows);
    }
}
