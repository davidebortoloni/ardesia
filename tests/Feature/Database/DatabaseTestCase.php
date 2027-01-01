<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Database;

use Ardesia\Config\Env;
use Ardesia\Database\Connection;
use Ardesia\Database\Database;
use Ardesia\Database\DatabaseConfig;
use Ardesia\Database\Driver;
use PHPUnit\Framework\TestCase;

/**
 * Runs on SQLite in memory, or on the server described by the DB_* variables.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected Database $database;

    protected function setUp(): void
    {
        $this->database = new Database(DatabaseConfig::fromEnv(new Env(getenv())));
        $id = match ($this->connection()->driver()) {
            Driver::MySql => 'bigint unsigned auto_increment primary key',
            Driver::Postgres => 'bigserial primary key',
            Driver::Sqlite => 'integer primary key autoincrement',
        };
        $json = $this->connection()->driver() === Driver::Postgres ? 'jsonb' : 'json';

        $this->connection()->unprepared('drop table if exists posts');
        $this->connection()->unprepared('drop table if exists people');
        $this->connection()->unprepared("create table people (id {$id}, name varchar(100) not null, email varchar(100) unique, age int, settings {$json}, created_at timestamp null)");
        $this->connection()->unprepared("create table posts (id {$id}, person_id bigint not null, title varchar(200) not null, votes int not null default 0)");
    }

    protected function tearDown(): void
    {
        $this->connection()->reset();
        $this->connection()->disconnect();
    }

    protected function connection(): Connection
    {
        return $this->database->connection();
    }

    protected function seed(): void
    {
        $this->database->table('people')->insert([
            ['name' => 'Anna', 'email' => 'anna@example.test', 'age' => 31, 'settings' => '{"theme":{"color":"red"}}'],
            ['name' => 'Bruno', 'email' => 'bruno@example.test', 'age' => 24, 'settings' => '{"theme":{"color":"blue"}}'],
            ['name' => 'Carla', 'email' => null, 'age' => 45, 'settings' => null],
        ]);
        $this->database->table('posts')->insert([
            ['person_id' => 1, 'title' => '100% slate', 'votes' => 5],
            ['person_id' => 1, 'title' => 'Chalk', 'votes' => 3],
            ['person_id' => 2, 'title' => '100 ways', 'votes' => 8],
        ]);
    }
}
