<?php

declare(strict_types=1);

namespace Ardesia\Queue;

enum QueueDriver: string
{
    /** Run the job at once, without a worker. */
    case Sync = 'sync';
    case Database = 'database';
    case Memory = 'memory';
}
