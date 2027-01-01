<?php

declare(strict_types=1);

namespace Ardesia\Database\Query;

enum Direction: string
{
    case Ascending = 'asc';
    case Descending = 'desc';
}
