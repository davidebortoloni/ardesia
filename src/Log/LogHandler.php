<?php

declare(strict_types=1);

namespace Ardesia\Log;

interface LogHandler
{
    public function write(LogRecord $record): void;
}
