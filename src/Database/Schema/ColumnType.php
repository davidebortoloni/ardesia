<?php

declare(strict_types=1);

namespace Ardesia\Database\Schema;

enum ColumnType
{
    case BigInteger;
    case Integer;
    case SmallInteger;
    case Decimal;
    case Double;
    case Boolean;
    case String;
    case Char;
    case Text;
    case LongText;
    case Json;
    case Uuid;
    case Date;
    case Time;
    case DateTime;
    case Binary;
}
