<?php

declare(strict_types=1);

namespace Ardesia\Database\Query;

use Ardesia\Database\Grammar\Grammar;

/**
 * A piece of SQL. Values never end up in the text: they go into the bindings.
 */
interface Expression
{
    public function toSql(Grammar $grammar, Bindings $bindings): string;
}
