<?php

declare(strict_types=1);

namespace Ardesia\Cache;

enum CacheDriver: string
{
    case File = 'file';
    case Database = 'database';
    case Redis = 'redis';
    case Memory = 'memory';
}
