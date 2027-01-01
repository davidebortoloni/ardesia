# How an application is made

## The folders

| Folder | What it holds |
| --- | --- |
| `app/` | Your classes. The folders inside are a habit, no rule depends on them. |
| `bootstrap/app.php` | Puts the application together: routes, middleware, commands, listeners. |
| `config/` | Settings that need more than a line in `.env`. |
| `database/` | Migrations, factories and seeders. |
| `public/` | What the web server shows. `index.php` receives every request. |
| `routes/` | The addresses. |
| `storage/` | What the application writes: files, logs, compiled views. |
| `views/` | The pages and their components. |

## The start

`bootstrap/app.php` is the list of everything the application has:

```php
<?php

use App\Commands\ImportBooks;
use App\Jobs\SendReport;
use App\Listeners\WelcomeUser;
use Ardesia\Foundation\Application;
use Ardesia\Http\Middleware\TrustProxies;
use Ardesia\Schedule\Schedule;
use Ardesia\Security\PreventForgery;
use Ardesia\Session\StartSession;

return Application::configure(dirname(__DIR__))
    ->routes('routes/web.php', StartSession::class, PreventForgery::class)
    ->routes('routes/api.php')
    ->middleware(TrustProxies::class)
    ->commands(ImportBooks::class)
    ->listeners(WelcomeUser::class)
    ->schedule(static function (Schedule $schedule): void {
        $schedule->job(new SendReport())->daily('07:30')->timezone('Europe/Rome');
    })
    ->create();
```

The middleware after a file of routes is for those routes only. `middleware()` is for every request.

Nothing is found by scanning folders, apart from views, migrations and the files in `config/`. To know whether a listener is connected, read this file.

## Settings

Values that change from one computer to another live in `.env`. Code never reads them: they become objects with typed properties while the application starts. Ask for the object where you need it:

```php
<?php

use Ardesia\Foundation\AppConfig;
use Ardesia\Foundation\Environment;

final readonly class Footer
{
    public function __construct(private AppConfig $app)
    {
    }

    public function text(): string
    {
        return $this->app->environment === Environment::Production ? $this->app->name : "{$this->app->name} (test)";
    }
}
```

For settings of your own, write a class and a file in `config/` that builds it:

```php
<?php

use Ardesia\Config\Env;

final readonly class ShopConfig
{
    public function __construct(public string $currency, public int $freeShippingFrom)
    {
    }
}

// config/shop.php
return static fn (Env $env): ShopConfig => new ShopConfig(
    currency: $env->string('SHOP_CURRENCY', 'EUR'),
    freeShippingFrom: $env->int('SHOP_FREE_SHIPPING', 50),
);
```

A value with the wrong type stops the application at the start, with the name of the variable. The same kind of file replaces a configuration of the framework: `config/auth.php` returns an `AuthConfig`.

## Services

The container builds objects by reading the types in their constructors. Most classes need no registration: ask for them in a constructor, in a controller method, in the `handle()` of a job or in a command.

An interface needs somebody to choose the class behind it. That is the work of a module:

```php
<?php

use Ardesia\Container\Container;
use Ardesia\Foundation\Module;

interface Payments
{
    public function charge(int $cents): string;
}

final readonly class CardPayments implements Payments
{
    public function charge(int $cents): string
    {
        return 'paid';
    }
}

final readonly class ShopModule implements Module
{
    public function register(Container $container): void
    {
        $container->singleton(Payments::class, CardPayments::class);
    }
}
```

Then add `->modules(new ShopModule())` in `bootstrap/app.php`.

| Method | How long the object lives |
| --- | --- |
| `bind()` | A new one every time. |
| `scoped()`, or `#[Scoped]` on the class | One for each request or job. |
| `singleton()`, or `#[Singleton]` on the class | One for the whole process. |

## One start, many requests

Under [FrankenPHP](production.md) an application starts once and then answers thousands of requests. Under PHP-FPM it starts for each of them. The code is the same.

Each request gets its own scope: the session, the logged in user and every `scoped` service live there and end with it. A singleton that asks for something of a single request is refused with an error the first time it is built, because it would show the data of one visitor to the next one.

A singleton that collects something while it works can implement `Ardesia\Container\Resettable`: its `reset()` runs after every request.

Static properties are shared between requests too, and nobody can check those for you. Keep what belongs to a visitor out of them.

## Errors

Throw an `HttpException` to answer with a status:

```php
<?php

use Ardesia\Http\HttpException;

throw new HttpException(409, 'This order has already been paid.');
```

With `APP_DEBUG=true` any other exception shows a page with the code and the stack. In production the visitor reads one sentence and the details go to the log. To use a page of yours write `views/errors/404.chalk.php`, or `views/errors/error.chalk.php` for every status: they receive `$status` and `$message`.

PHP warnings count as errors: reading an array key that does not exist stops there.

```php
<?php

use Ardesia\Foundation\Application;
use Ardesia\Foundation\ExceptionHandler;
use Ardesia\Http\Request;
use Ardesia\Http\Response;

final class OutOfStock extends RuntimeException
{
}

return Application::configure(dirname(__DIR__))
    ->exceptions(static function (ExceptionHandler $errors): void {
        $errors->render(OutOfStock::class, static fn (OutOfStock $error, Request $request): Response => Response::json(['message' => 'Sold out'], 409));
        $errors->ignore(OutOfStock::class);
    })
    ->create();
```

`render()` decides the answer, `ignore()` keeps it out of the log.
