<p>
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="art/ardesia-logo-negative.svg">
    <img src="art/ardesia-logo.svg" alt="Ardesia" height="72">
  </picture>
</p>

A full-stack PHP framework written from scratch for PHP 8.5. It keeps what makes Laravel pleasant to use (routes, controllers, models, migrations, queues, one command line) and drops what thirteen versions of backward compatibility left behind.

> **Early work in progress.** Ardesia is being built in the open, one commit at a time. Nothing here is ready for production yet.

*Ardesia* is Italian for slate: the clean board you start writing on.

## Principles

- **Typed end to end.** Configuration, models and requests are real classes with typed properties. PHPStan runs at its highest level on the whole framework.
- **Built for workers.** The application boots once and serves many requests. Every request gets its own scope, and a singleton that tries to hold per-request state is an error.
- **No runtime dependencies.** PHP and its extensions, nothing else.
- **Not a drop-in replacement.** Laravel applications will not run on it unchanged. That is the point.

## Status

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
| Starter application, documentation, benchmark | next |

## Development

    composer install
    composer check   # static analysis and tests

## License

MIT. Ardesia is an independent project, not affiliated with Laravel.
