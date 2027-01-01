<?php

declare(strict_types=1);

namespace Ardesia\Database;

use Ardesia\Database\Grammar\Grammar;
use Ardesia\Database\Grammar\MySqlGrammar;
use Ardesia\Database\Grammar\PostgresGrammar;
use Ardesia\Database\Grammar\SqliteGrammar;
use Ardesia\Database\Schema\MySqlSchemaGrammar;
use Ardesia\Database\Schema\PostgresSchemaGrammar;
use Ardesia\Database\Schema\SchemaGrammar;
use Ardesia\Database\Schema\SqliteSchemaGrammar;

enum Driver: string
{
    case MySql = 'mysql';
    case Postgres = 'pgsql';
    case Sqlite = 'sqlite';

    public function grammar(): Grammar
    {
        return match ($this) {
            self::MySql => new MySqlGrammar(),
            self::Postgres => new PostgresGrammar(),
            self::Sqlite => new SqliteGrammar(),
        };
    }

    public function schemaGrammar(): SchemaGrammar
    {
        return match ($this) {
            self::MySql => new MySqlSchemaGrammar($this->grammar()),
            self::Postgres => new PostgresSchemaGrammar($this->grammar()),
            self::Sqlite => new SqliteSchemaGrammar($this->grammar()),
        };
    }

    public function defaultPort(): int
    {
        return match ($this) {
            self::MySql => 3306,
            self::Postgres => 5432,
            self::Sqlite => 0,
        };
    }

    public function defaultDatabase(): string
    {
        return $this === self::Sqlite ? ':memory:' : 'ardesia';
    }
}
