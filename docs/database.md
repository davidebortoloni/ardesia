# Database

MySQL 8, PostgreSQL and SQLite. The tests of the framework run on all three.

`.env` describes the connection:

```ini
DB_DRIVER=pgsql
DB_HOST=127.0.0.1
DB_DATABASE=shop
DB_USERNAME=shop
DB_PASSWORD=
```

For more than one, return a `DatabaseConfig` from `config/database.php`:

```php
<?php

use Ardesia\Config\Env;
use Ardesia\Database\ConnectionConfig;
use Ardesia\Database\DatabaseConfig;
use Ardesia\Database\Driver;

return static fn (Env $env): DatabaseConfig => new DatabaseConfig([
    'default' => new ConnectionConfig(Driver::Postgres, 'shop', $env->string('DB_HOST', '127.0.0.1'), username: 'shop', password: $env->required('DB_PASSWORD')),
    'archive' => new ConnectionConfig(Driver::MySql, 'archive', 'archive.internal', username: 'reader', password: $env->required('ARCHIVE_PASSWORD')),
]);
```

## Queries

```php
<?php

use Ardesia\Database\Database;
use Ardesia\Database\Query\Conditions;

final readonly class Reports
{
    public function __construct(private Database $database)
    {
    }

    /** @return list<array<string, mixed>> */
    public function bestSellers(DateTimeImmutable $since): array
    {
        return $this->database->table('order_lines')
            ->join('books', 'books.id', '=', 'order_lines.book_id')
            ->select('books.title')
            ->selectRaw('sum(order_lines.copies) as sold')
            ->where('order_lines.created_at', '>=', $since)
            ->where(static fn (Conditions $book) => $book->where('books.price', '<', 20)->orWhere('books.is_new', true))
            ->groupBy('books.title')
            ->having(static fn (Conditions $group) => $group->whereRaw('sum(order_lines.copies) > ?', [10]))
            ->orderByDesc('sold')
            ->limit(10)
            ->rows();
    }

    public function raise(int $book, int $cents): void
    {
        $this->database->table('books')->where('id', $book)->increment('price_cents', $cents, ['updated_at' => new DateTimeImmutable()]);
    }
}
```

Values are always bound, never written in the SQL. Names are quoted. `selectRaw` and `whereRaw` take SQL by hand, with `?` in the place of the values.

A `null` in `where('closed_at', null)` becomes `IS NULL`. An `update()` or a `delete()` without conditions touches the whole table, as in SQL.

Other methods: `first`, `firstOrFail`, `find`, `value`, `pluck`, `exists`, `count`, `sum`, `avg`, `min`, `max`, `whereIn`, `whereNull`, `whereBetween`, `whereColumn`, `whereContains`, `whereExists`, `leftJoin`, `union`, `insert`, `insertGetId`, `insertOrIgnore`, `upsert`, `lock`, `cursor` and `chunkById` for large tables.

For a whole query by hand there is the connection:

```php
<?php

use Ardesia\Database\Database;

function sizes(Database $database): array
{
    return $database->connection()->select('select size, count(*) as total from shirts where shop = ? group by size', [3]);
}
```

## Pages

```php
<?php

use Ardesia\Database\Database;
use Ardesia\Pagination\CursorPage;
use Ardesia\Pagination\CursorRequest;
use Ardesia\Pagination\Page;
use Ardesia\Pagination\PageRequest;

final readonly class NewsController
{
    public function __construct(private Database $database)
    {
    }

    /** ?page=3, with the total and the links. In a view, <x-pagination :page="$page" /> */
    public function pages(PageRequest $request): Page
    {
        return $this->database->table('news')->orderByDesc('id')->paginate($request->size(20));
    }

    /** ?cursor=…, always fast: for endless lists, where nobody asks for page 3000. */
    public function feed(CursorRequest $request): CursorPage
    {
        return $this->database->table('news')->orderByDesc('id')->cursorPaginate($request);
    }
}
```

## Transactions

```php
<?php

use Ardesia\Database\Database;
use Ardesia\Database\Query\Lock;

final readonly class Warehouse
{
    public function __construct(private Database $database)
    {
    }

    public function take(int $book, int $copies): bool
    {
        return $this->database->transaction(function () use ($book, $copies): bool {
            $left = (int) $this->database->table('stock')->where('book_id', $book)->lock(Lock::ForUpdate)->value('copies');

            if ($left < $copies) {
                return false;
            }

            $this->database->table('stock')->where('book_id', $book)->decrement('copies', $copies);

            return true;
        }, attempts: 3);
    }
}
```

An exception undoes everything. `attempts` repeats the work when two transactions block each other. Transactions can be nested. Jobs and mails that are queued inside a transaction leave only after it is confirmed.

## Migrations

`php ardesia make:migration create_books_table` writes the file, and the name decides if it starts as a new table or as a change.

```php
<?php

use Ardesia\Database\Migrations\Migration;
use Ardesia\Database\Schema\OnDelete;
use Ardesia\Database\Schema\Schema;
use Ardesia\Database\Schema\Table;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->create('books', static function (Table $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained(onDelete: OnDelete::Cascade);
            $table->string('title');
            $table->string('isbn', 13)->unique();
            $table->decimal('price', 8, 2);
            $table->boolean('is_new')->default(true);
            $table->json('details')->nullable();
            $table->timestamps();
            $table->index(['author_id', 'created_at']);
        });
    }

    public function down(Schema $schema): void
    {
        $schema->drop('books');
    }
};
```

| Command | What it does |
| --- | --- |
| `migrate` | Runs what has not run yet. `--fresh` deletes every table first, `--seed` also fills them. |
| `migrate:rollback` | Undoes the last run |
| `migrate:status` | Shows what has run |
| `db:seed` | Runs `Database\Seeders\DatabaseSeeder` |

In production the commands that can lose data ask for `--force`. Two servers that start `migrate` together do not run it twice: the second waits for the first.

Dates are stored in UTC and come back as `DateTimeImmutable`.
