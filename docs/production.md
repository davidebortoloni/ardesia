# Going online

## The server

Any server with PHP 8.5 works. There are two ways to run it.

**FrankenPHP in worker mode** starts the application once and keeps it in memory. This is the fastest way. A `Caddyfile` in the folder of the application:

```
shop.example.com {
	encode zstd br gzip
	php_server {
		root /srv/shop/public
		worker index.php
	}
}
```

Start it with `frankenphp run`. The certificate for HTTPS comes by itself. A worker is replaced every 1000 requests; `WORKER_REQUESTS` changes the number.

**PHP-FPM with nginx or Apache** starts the application at every request, as most PHP sites do. Point the web server to `public/`, and send to `index.php` every address that is not a file.

Both run the same `public/index.php`.

## The settings

In the `.env` of the server:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://shop.example.com
APP_KEY=
QUEUE_DRIVER=database
CACHE_DRIVER=redis
SESSION_DRIVER=database
MAIL_DRIVER=smtp
```

`php ardesia key:generate` writes the key. Keep it: changing it makes the links already sent and the encrypted values unreadable.

Behind a proxy or a load balancer, add `TrustProxies` with its addresses, or every visitor will seem to come from the proxy:

```php
<?php

use Ardesia\Foundation\Application;
use Ardesia\Http\Middleware\Configured;
use Ardesia\Http\Middleware\TrustProxies;

return Application::configure(dirname(__DIR__))
    ->middleware(new Configured(TrustProxies::class, ['proxies' => ['10.0.0.0/8'], 'hosts' => ['shop.example.com']]))
    ->create();
```

## A release

```shell
git pull
composer install --no-dev --optimize-autoloader
php ardesia views:compile
php ardesia migrate --force
php ardesia queue:restart
```

Then reload FrankenPHP with `frankenphp reload --force`, or PHP-FPM, so that the new code is loaded. Without `--force` FrankenPHP does nothing when the `Caddyfile` is the same as before.

`storage/` must be writable by the user of the web server.

## What runs next to it

A worker for the jobs, kept alive by systemd or Supervisor:

```ini
[Service]
WorkingDirectory=/srv/shop
ExecStart=/usr/bin/php ardesia queue:work
Restart=always
User=www-data
```

And cron for the [schedule](background.md#schedule):

```
* * * * * cd /srv/shop && php ardesia schedule:run
```

## PHP settings that matter

Under PHP-FPM turn on OPcache, with `opcache.validate_timestamps=0` if the server is reloaded at every release. The extension `pcntl` lets the workers finish their job when they are asked to stop.
