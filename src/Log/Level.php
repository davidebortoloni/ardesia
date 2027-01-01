<?php

declare(strict_types=1);

namespace Ardesia\Log;

enum Level: string
{
    case Debug = 'debug';
    case Info = 'info';
    case Notice = 'notice';
    case Warning = 'warning';
    case Error = 'error';
    case Critical = 'critical';

    public function includes(self $other): bool
    {
        return $other->severity() >= $this->severity();
    }

    private function severity(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
