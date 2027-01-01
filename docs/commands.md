# Commands

`php ardesia` lists every command, and `php ardesia help migrate` explains one.

## Writing files

```shell
php ardesia make:model Book -m
php ardesia make:controller Admin/BookController
php ardesia make:migration add_price_to_books
```

There are also `make:request`, `make:middleware`, `make:command`, `make:event`, `make:listener`, `make:job`, `make:mail`, `make:policy`, `make:seeder`, `make:factory`, `make:test`, `make:view` and `make:component`. What they write is short and passes PHPStan.

## A command of yours

The parameters of `__invoke()` are the arguments and the options, with their types:

```php
<?php

namespace App\Commands;

use App\Models\Book;
use Ardesia\Console\Argument;
use Ardesia\Console\Command;
use Ardesia\Console\Option;
use Ardesia\Console\Output;

#[Command('books:import', 'Read the books from a file')]
final readonly class ImportBooks
{
    public function __invoke(
        Output $output,
        #[Argument('A CSV file with the title in the first column')] string $file,
        #[Option('Stop after this many')] int $limit = 1000,
        #[Option('Only count them', short: 'd')] bool $dryRun = false,
    ): int {
        if (! is_file($file)) {
            $output->error("{$file} does not exist.");

            return 1;
        }

        $titles = array_slice(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], 0, $limit);

        foreach ($dryRun ? [] : $titles as $title) {
            Book::create(title: $title);
        }

        $output->success(count($titles).' books');

        return 0;
    }
}
```

Add the class to `->commands(ImportBooks::class)` in `bootstrap/app.php`, then:

```shell
php ardesia books:import spring.csv --limit=50 --dry-run
```

Classes among the parameters are services. A scalar without `#[Option]` is an argument. A `bool` option is a flag, an enum accepts its values, and `string ...$files` takes all the arguments that are left. A command that returns nothing has succeeded.

`Output` writes lines, tables and colors, and asks questions with `ask()` and `confirm()`.
