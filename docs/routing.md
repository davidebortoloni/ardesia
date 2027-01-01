# Routes and controllers

## Routes

A file of routes returns a function that receives the router:

```php
<?php

use App\Controllers\BookController;
use Ardesia\Routing\Router;

return static function (Router $route): void {
    $route->get('/books', [BookController::class, 'index'])->name('books.index');
    $route->post('/books', [BookController::class, 'store']);
    $route->get('/about', static fn (): string => 'About us');
    $route->redirect('/old-books', '/books', 301);
};
```

There are `get`, `post`, `put`, `patch`, `delete` and `match` for more than one method. A class with `__invoke()` can be given by its name alone.

Browsers send forms only with GET and POST. For the other methods write `@method('DELETE')` inside the form.

## Parameters

The name in the address is the name of the parameter, and its type decides what is accepted:

```php
<?php

use App\Models\Book;
use Ardesia\Routing\Router;

enum Shelf: string
{
    case Novels = 'novels';
    case Essays = 'essays';
}

return static function (Router $route): void {
    // /orders/12 arrives as a number, /orders/abc answers 404.
    $route->get('/orders/{id}', static fn (int $id): array => ['id' => $id]);

    // Only the values of the enum.
    $route->get('/shelves/{shelf}', static fn (Shelf $shelf): string => $shelf->name);

    // The model with this key, or with this value in a column.
    $route->get('/books/{book}', static fn (Book $book): Book => $book);
    $route->get('/read/{book:isbn}', static fn (Book $book): Book => $book);

    // A parameter that can be missing, and one that takes the rest of the path.
    $route->get('/news/{year?}', static fn (int $year = 2027): int => $year);
    $route->get('/docs/{page*}', static fn (string $page): string => $page);

    // A condition, for routes that would answer the same addresses.
    $route->get('/users/{id}', static fn (int $id): int => $id)->whereNumber('id');
    $route->get('/users/{name}', static fn (string $name): string => $name);
};
```

Any class can come from an address if it implements `Ardesia\Routing\RouteBound`.

## Groups

`prefix()`, `middleware()` and `name()` return another router. What you add to it does not touch the routes outside:

```php
<?php

use App\Controllers\Admin\BookController;
use Ardesia\Auth\Authenticate;
use Ardesia\Cache\Throttle;
use Ardesia\Routing\Router;

return static function (Router $route): void {
    $route->prefix('/admin')->name('admin.')->middleware(Authenticate::class)->group(static function (Router $route): void {
        // index, store, show, update and destroy
        $route->resource('/books', 'book', BookController::class);
    });

    $route->post('/contact', [BookController::class, 'contact'])->middleware(Throttle::perMinute(5));
};
```

## Addresses

`UrlGenerator` writes the address of a named route. In a view use `@route`.

```php
<?php

use App\Models\Book;
use Ardesia\Routing\SignedUrls;
use Ardesia\Routing\UrlGenerator;

final readonly class Links
{
    public function __construct(private UrlGenerator $urls, private SignedUrls $signed)
    {
    }

    public function book(Book $book): string
    {
        // Values that are not in the path go after the question mark.
        return $this->urls->route('books.show', ['book' => $book, 'from' => 'mail']);
    }

    /** Good for a day. Who changes a letter gets a 403 from the RequireSignature middleware. */
    public function invoice(int $order): string
    {
        return $this->signed->route('invoice', ['order' => $order], seconds: 86_400);
    }
}
```

## Controllers

A controller is a class like the others. The services it needs go in the constructor, what changes with the request goes in the method:

```php
<?php

use App\Models\Book;
use App\Requests\NewBook;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Ardesia\Log\Logger;
use Ardesia\Pagination\Page;
use Ardesia\Pagination\PageRequest;

final readonly class BookController
{
    public function __construct(private Logger $log)
    {
    }

    /** @return Page<Book> */
    public function index(PageRequest $page, Request $request): Page
    {
        return Book::query()
            ->when($request->query->has('q'), static fn ($books) => $books->whereContains('title', (string) $request->query->string('q')))
            ->paginate($page);
    }

    public function store(NewBook $data): Response
    {
        $book = Book::create(...$data->toArray());
        $this->log->info('New book', ['id' => $book->id]);

        return Response::json($book, 201);
    }

    public function destroy(Book $book): void
    {
        $book->delete();
    }
}
```

What a method returns becomes the answer:

| Returned | Answer |
| --- | --- |
| `Response` | As it is |
| `View` | The page |
| A model, a collection, a page of results, an array | JSON |
| A string | HTML |
| `null`, or nothing | 204, without a body |

`Response` has `json`, `html`, `text`, `redirect`, `noContent`, `stream` and `download`, and `withHeader()` and `withCookie()`.

## The request

`Request` cannot be changed. `query` and `input` read the values with a type, and give the default when the type is wrong:

```php
<?php

use Ardesia\Http\Request;

function read(Request $request): void
{
    $page = $request->query->int('page', 1);
    $city = $request->input->string('address.city');
    $newsletter = $request->input->bool('newsletter');
    $language = $request->headers->get('Accept-Language');
    $photo = $request->file('photo');
    $address = $request->ip;
}
```

For anything more than a couple of values, [validation](validation.md) is shorter and safer.

## Middleware

```php
<?php

use Ardesia\Http\Middleware\Middleware;
use Ardesia\Http\Request;
use Ardesia\Http\Response;

final readonly class NoIndex implements Middleware
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request)->withHeader('X-Robots-Tag', 'noindex');
    }
}
```

`php ardesia make:middleware NoIndex` writes the file. When a middleware needs options, give it a static method that returns a `Configured`, as `Throttle::perMinute(60)` does.

An exception becomes a response at the layer where it was thrown, so the middleware outside still runs: an error keeps its headers, and the session is saved.
