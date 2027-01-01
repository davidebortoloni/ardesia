# Coming from Laravel

Ardesia takes its shape from Laravel, so the first hour is easy. It does not share its code: a Laravel application does not run here, and neither do its packages.

| In Laravel | Here |
| --- | --- |
| `Route::get(...)` | `$route->get(...)`, on the router that the file receives |
| `config('app.url')` | Ask for `AppConfig` and read `$app->url` |
| `env()` in the code | Only in the files of `config/` |
| `FormRequest` with `rules()` | A class that extends `Data`, with types and attributes |
| `$request->validate([...])` | The same class |
| `$fillable`, `$casts`, `$hidden` | Typed properties, `private(set)` and `#[Hidden]` |
| `$post->comments()->where(...)` | `$post->related('comments')->where(...)` |
| `$post->tags()->sync([...])` | `$post->links('tags')->sync([...])` |
| `Model::with(...)` against N+1 queries | Relations load once for the whole list. `with()` still loads them ahead. |
| `User::factory()->create([...])` | `new UserFactory()->create(name: 'Ada')` |
| `event(new Paid($order))` | `$events->dispatch(new Paid($order))` |
| `SendMail::dispatch($order)` | `$queue->push(new SendMail($order))` |
| `Cache::remember(...)`, `Log::info(...)`, `Http::get(...)` | `$cache->remember(...)`, `$logger->info(...)`, `$http->get(...)` |
| `Auth::user()` | `#[CurrentUser] User $user` |
| `@csrf` | Nothing to write |
| `@extends`, `@section`, `@yield` | A layout is a component: `<x-layout>` |
| `php artisan` | `php ardesia` |
| Octane | The same `index.php` runs as a FrankenPHP worker |

There are no facades and no global helpers. A class says in its constructor, or in its parameters, what it uses.

## What is missing

Ardesia is young. These parts of Laravel have nothing in their place yet:

- Relations through another table (`hasManyThrough`) and polymorphic ones
- Encrypted columns
- Changing the type of a column on SQLite
- `upsert` on MariaDB, and SQL Server as a database
- Broadcasting and notifications
- Queues on Redis, Amazon SQS and Beanstalkd: for now they use the database
- Mail through the API of a provider, and DKIM signatures: for now SMTP
- Login with Google, GitHub and other services; two-factor login
- The connection with Vite: files in `public/` are served as they are
- A console to try code (`tinker`)

If one of these stops you, [open an issue](https://github.com/davidebortoloni/ardesia/issues).
