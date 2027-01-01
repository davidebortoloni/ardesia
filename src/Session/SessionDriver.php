<?php

declare(strict_types=1);

namespace Ardesia\Session;

enum SessionDriver: string
{
    case File = 'file';
    case Database = 'database';
    case Memory = 'memory';
}
