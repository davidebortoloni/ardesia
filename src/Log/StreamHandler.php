<?php

declare(strict_types=1);

namespace Ardesia\Log;

/**
 * One JSON object per line, to a file or to php://stderr.
 */
final readonly class StreamHandler implements LogHandler
{
    public function __construct(private string $path)
    {
    }

    public function write(LogRecord $record): void
    {
        $line = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        file_put_contents($this->path, $line."\n", str_contains($this->path, '://') ? 0 : FILE_APPEND | LOCK_EX);
    }
}
