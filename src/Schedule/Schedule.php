<?php

declare(strict_types=1);

namespace Ardesia\Schedule;

use Ardesia\Queue\Job;
use Closure;

/** What the application does by itself, and when. */
final class Schedule
{
    /** @var list<Task> */
    public private(set) array $tasks = [];

    /** @param string $line as it would be written after "php ardesia" */
    public function command(string $line): Task
    {
        return $this->tasks[] = new Task($line, $line);
    }

    /** Push a job to its queue. */
    public function job(Job $job): Task
    {
        return $this->tasks[] = new Task($job::class, $job);
    }

    /** @param Closure $callback its parameters are injected */
    public function call(string $name, Closure $callback): Task
    {
        return $this->tasks[] = new Task($name, $callback);
    }
}
