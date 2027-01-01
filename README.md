<p>
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="art/ardesia-logo-negative.svg">
    <img src="art/ardesia-logo.svg" alt="Ardesia" height="72">
  </picture>
</p>

A full-stack PHP framework written from scratch for PHP 8.5. It works the way Laravel does: routes, controllers, models, migrations, queues, one command line. All the code behind them is new, and has no history to stay compatible with.

*Ardesia* is Italian for slate, the stone of the old school blackboards.

```php
final readonly class PostController
{
    public function index(PageRequest $page): View
    {
        return new View('posts.index', posts: Post::query()->with('user')->latest()->paginate($page));
    }

    public function store(NewPost $data, #[CurrentUser] User $user, Queue $queue): Response
    {
        $post = Post::create(...$data->toArray(), user: $user);
        $queue->push(new TellFollowers($post));

        return Response::redirect("/posts/{$post->slug}");
    }
}
```

`NewPost` is a class with typed properties, checked before the method runs. `Post` has its columns as typed properties. The job waits in the queue as JSON you can read.

> **Version 0.1.** It works and it is tested, and nobody has run it in production yet. Things will change before 1.0. Use it to read, to play and for small projects of your own.

## Try it

You need PHP 8.5 with `pdo_sqlite`, and [Composer](https://getcomposer.org).

```shell
composer global require ardesia/framework
ardesia new blog --login
cd blog
php ardesia serve
```

If the terminal does not find `ardesia`, add the folder printed by `composer global config bin-dir --absolute` to your `PATH`.

Then follow [the first page of the documentation](docs/first-application.md), which builds a small blog. All the pages are in [docs](docs/README.md) and on [ardesiaphp.com](https://ardesiaphp.com/docs/).

## How it is made

- **Typed end to end.** Settings, models, requests and views have typed values. PHPStan runs at its strictest level on the framework and on the starter application.
- **Made to stay in memory.** The application starts once and answers many requests. Each request has a scope of its own, and a shared service that asks for something of a single request is refused with an error.
- **No dependencies.** PHP and its extensions. PHPUnit and PHPStan are used only to develop it.
- **Tested on real servers.** The database code runs on MySQL, PostgreSQL and SQLite. Mail, files on S3 and HTTP calls are tested against servers that answer.

## How fast it is

The small API that Laravel used to compare Laravel PHP, Go and Rust, on one CPU core:

| Version | Requests per second |
| --- | ---: |
| PHP without a framework | 2,183 |
| Laravel Rust 0.1.0 | 2,134 |
| Laravel Go 0.1.1 | 1,634 |
| **Ardesia 0.1** | **1,043** |
| Laravel PHP 13.42 with Octane | 90 |

It is one API on one machine, measured by the author of Ardesia. [How it was measured, and how to run it again](benchmark/README.md).

## What there is

| Component | State |
| --- | --- |
| Container, configuration, boot | done |
| HTTP, routing, middleware, error handling | done |
| Query builder, schema, migrations (MySQL, PostgreSQL, SQLite) | done |
| Typed models, relations, pagination | done |
| Command line and generators | done |
| Validation, sessions, authentication, policies, cache, rate limits | done |
| Events, queues, scheduler, mail, files, HTTP client | done |
| Views, layouts, components and error pages | done |
| Starter application, login pages, test helpers | done |
| Documentation | done |
| Benchmark against Laravel | done |
| Queues on Redis, polymorphic relations, encrypted columns | planned |

[Coming from Laravel](docs/laravel.md) lists what is different and everything that is missing.

## Working on it

```shell
composer install
composer check
```

`composer check` runs PHPStan and the tests. They use SQLite; with `DB_DRIVER`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` they run on another database, which must be empty because the tests delete what they find.

Found a mistake? [Open an issue](https://github.com/davidebortoloni/ardesia/issues). For a security problem write to ciao@ardesiaphp.com, as [this page](.github/SECURITY.md) says.

## License

MIT. Ardesia is an independent project, not affiliated with Laravel. Laravel is a trademark of its owner.
