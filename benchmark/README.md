# Benchmark

The API of [Laravel's own benchmark](https://github.com/laravel/laravel-framework-benchmarking-2026), written with Ardesia. `GET /api/v1/chirps` returns a page of 50 messages with their authors, `GET /api/v1/chirps/{id}` returns one message. MySQL holds 200 messages by 10 authors.

## Results, 1 January 2027

Official mix of requests, 32 connections, the application on one CPU core. Median of 3 rounds of 10 seconds each, in a different order every time. No request failed.

| Version | Requests per second | CPU per request | p95 |
| --- | ---: | ---: | ---: |
| PHP without a framework | 2,183 | 0.45 ms | 21 ms |
| Laravel Rust 0.1.0 | 2,134 | 0.47 ms | 19 ms |
| Laravel Go 0.1.1 | 1,634 | 0.61 ms | 27 ms |
| **Ardesia 0.1** | **1,043** | 0.95 ms | 40 ms |
| Laravel PHP 13.42 with Octane | 90 | 11.1 ms | 404 ms |

At 50 requests per second, a load that all of them can handle, the median answer takes 2.7 ms with Ardesia and 14.2 ms with Laravel PHP.

## How it was measured

- The three Laravel versions are the official code at commit `820bd6cd`, unchanged. Laravel PHP has its configuration and its routes cached, and no development packages.
- Every version reads the same rows with the same three queries for a page. Ardesia and Laravel PHP return the same data: Ardesia does not escape the slashes in JSON, and the text of a 404 is different.
- Both PHP frameworks run on FrankenPHP 1.13.6 with PHP 8.5.13, 4 workers replaced every 500 requests, without JIT.
- "PHP without a framework" is four small classes that do only this. It shows how much room there is above a framework.
- One server with an AMD EPYC processor: the application on core 2, [oha](https://github.com/hatoo/oha) on cores 4 to 7, MySQL 8.4 free to use any core. No TLS and no compression.

It is one small API on one machine, measured by the author of Ardesia. An application that spends its time waiting for slow queries or other services will see a smaller difference.

## Run it again

You need FrankenPHP with PHP 8.5, MySQL 8 and oha. In this folder:

```shell
composer install --no-dev --optimize-autoloader
mysql -e "CREATE DATABASE ardesia_benchmark"
mysql ardesia_benchmark < database.sql

export APP_KEY=$(php -r 'echo "base64:", base64_encode(random_bytes(32));')
export DB_DRIVER=mysql DB_DATABASE=ardesia_benchmark DB_USERNAME=root DB_PASSWORD=
export PORT=8107 WORKERS=4 WORKER_REQUESTS=500
taskset -c 2 frankenphp run
```

And in another terminal:

```shell
php urls.php > urls.txt
taskset -c 4-7 oha -z 10s -c 32 --disable-compression --urls-from-file urls.txt
```
