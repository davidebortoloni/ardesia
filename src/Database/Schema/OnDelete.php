<?php

declare(strict_types=1);

namespace Ardesia\Database\Schema;

/** What happens to a row when the one it points to is deleted. */
enum OnDelete: string
{
    case Restrict = 'restrict';
    case Cascade = 'cascade';
    case SetNull = 'set null';
}
