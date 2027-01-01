<?php

declare(strict_types=1);

namespace Ardesia\Log;

/** Keeps the records, so that tests can read them. */
final class MemoryHandler implements LogHandler
{
    /** @var list<LogRecord> */
    public private(set) array $records = [];

    public function write(LogRecord $record): void
    {
        $this->records[] = $record;
    }
}
