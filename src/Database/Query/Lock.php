<?php

declare(strict_types=1);

namespace Ardesia\Database\Query;

enum Lock
{
    case ForUpdate;
    case Shared;

    /** Ignore the rows somebody else has locked, as a queue does. */
    case SkipLocked;
}
