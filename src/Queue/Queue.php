<?php

declare(strict_types=1);

namespace Ardesia\Queue;

use Ardesia\Container\Container;
use Ardesia\Container\Scoped;
use Ardesia\Database\Database;
use ReflectionClass;

/**
 * Puts jobs aside for a worker. A job pushed inside a transaction leaves only
 * when the transaction is committed: a worker never looks for a row that is
 * not there yet, and nothing starts if the transaction fails.
 */
#[Scoped]
final readonly class Queue
{
    public function __construct(private QueueConfig $config, private Container $scope)
    {
    }

    /** @param int $delay seconds to wait before it can start */
    public function push(Job $job, ?Queued $options = null, int $delay = 0): void
    {
        $options ??= self::optionsOf($job);

        $this->scope->make(Database::class)->connection()->afterCommit(function () use ($job, $options, $delay): void {
            if ($this->config->driver === QueueDriver::Sync) {
                $this->scope->make(Worker::class)->handle($job);
            } else {
                $this->scope->make(QueueStore::class)->push($options->queue, Payload::encode($job), $delay);
            }
        });
    }

    public static function optionsOf(Job $job): Queued
    {
        $class = $job instanceof HandleEvent ? $job->listener : $job::class;

        return (new ReflectionClass($class)->getAttributes(Queued::class)[0] ?? null)?->newInstance() ?? new Queued();
    }
}
