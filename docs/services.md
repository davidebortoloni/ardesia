# Mail, files, cache and other services

Each service is a class that you ask for in a constructor or in a method.

## Mail

```php
<?php

namespace App\Mail;

use App\Models\Order;
use Ardesia\Mail\Attachment;
use Ardesia\Mail\Mailable;
use Ardesia\Mail\Message;

final readonly class Receipt implements Mailable
{
    public function __construct(public Order $order)
    {
    }

    public function message(): Message
    {
        return new Message("Your order {$this->order->number}")
            ->view('mails.receipt', order: $this->order)
            ->attach(new Attachment('terms.txt', 'Returns within 30 days.', 'text/plain'))
            ->replyTo('shop@example.com');
    }
}
```

```chalk
<x-mail title="Thank you for your order">
    <p>We are packing it now.</p>
    <x-mail.button href="@route('orders.show', order: $order)">See the order</x-mail.button>
</x-mail>
```

```php
<?php

use App\Mail\Receipt;
use App\Models\Order;
use Ardesia\Mail\Mailer;

function confirm(Order $order, Mailer $mailer): void
{
    $mailer->send(new Receipt($order), $order->email);
    $mailer->queue(new Receipt($order), 'Shop <copies@example.com>'); // from a worker
}
```

The version in plain text is made from the HTML. While developing, `MAIL_DRIVER=file` writes the messages in `storage/mail`, where any mail program opens them. `MAIL_DRIVER=smtp` sends them with the `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME` and `MAIL_PASSWORD` of `.env`.

## Files

```php
<?php

use Ardesia\Files\Files;
use Ardesia\Http\UploadedFile;

final readonly class Photos
{
    public function __construct(private Files $files)
    {
    }

    public function add(UploadedFile $photo): string
    {
        // The name is invented and the extension comes from the content.
        $path = $this->files->store($photo, 'photos', disk: 'public');

        return $this->files->disk('public')->url($path);
    }

    /** An address that works for ten minutes. */
    public function invoice(int $order): string
    {
        return $this->files->disk()->temporaryUrl("invoices/{$order}.pdf", seconds: 600);
    }
}
```

Two disks are always there: `private`, which is the default, and `public`, whose files the web server shows after `php ardesia files:link`. A disk has `read`, `stream`, `write`, `exists`, `delete`, `copy`, `move`, `size`, `list`, `url` and `temporaryUrl`.

For Amazon S3, or a service that speaks the same language, write `config/files.php`:

```php
<?php

use Ardesia\Config\Env;
use Ardesia\Files\FilesConfig;
use Ardesia\Files\S3Config;

return static fn (Env $env): FilesConfig => new FilesConfig(disks: [
    'photos' => new S3Config(
        bucket: 'shop-photos',
        key: $env->required('S3_KEY'),
        secret: $env->required('S3_SECRET'),
        region: 'eu-south-1',
    ),
]);
```

`endpoint` is for the other services, and `bucketInPath: true` for the ones that want the bucket after the host.

## Cache

```php
<?php

use App\Models\Book;
use Ardesia\Cache\Cache;

final readonly class Window
{
    public function __construct(private Cache $cache)
    {
    }

    /** @return list<string> */
    public function titles(): array
    {
        return $this->cache->remember('window.titles', 600, static fn (): array => Book::query()->latest()->limit(8)->pluck('title')->all());
    }

    public function rebuild(): bool
    {
        // One process at a time; the lock ends by itself after a minute.
        return $this->cache->lock('window', seconds: 60)->run(fn () => $this->cache->forget('window.titles'));
    }
}
```

Values are texts, numbers, booleans and arrays of them. Objects are refused: a cached object breaks at the first release that changes its class. `CACHE_DRIVER` is `file`, `database`, `redis` or `memory`.

## Calls to other servers

```php
<?php

use Ardesia\Http\Method;
use Ardesia\HttpClient\HttpClient;

final readonly class Weather
{
    private HttpClient $http;

    public function __construct(HttpClient $http)
    {
        $this->http = $http->baseUrl('https://api.example.com')->timeout(5)->retry(3);
    }

    public function today(string $city): string
    {
        return (string) $this->http->get('/today', ['city' => $city])->throw()->json('weather.summary', 'unknown');
    }

    /**
     * All together, in the time of the slowest.
     *
     * @param list<string> $cities
     */
    public function many(array $cities): array
    {
        return $this->http->all(array_map(fn (string $city) => $this->http->request(Method::Get, '/today', query: ['city' => $city]), $cities));
    }
}
```

`post`, `put` and `patch` send JSON, `form` sends a form, `download` writes the answer to a file. An answer with an error status is not an exception until you call `throw()`.

## Log

`Ardesia\Log\Logger` has `debug`, `info`, `warning`, `error` and `critical`, each with a message and an array of details. Every line is a JSON object. `LOG_PATH` says where, and starts as the error output of the process: under systemd, FrankenPHP or a container the lines go where the others are. `LOG_LEVEL` says from which level.

## Languages

Texts live in `lang/en.php`, `lang/it.php` and so on, as arrays. Dots reach the nested ones:

```php
<?php

return [
    'cart' => [
        'title' => 'Your cart, :name',
        'items' => 'empty|one book|:count books',
    ],
];
```

In a view write `@t('cart.title', name: $user->name)` and `@choose('cart.items', $count)`. In a class ask for `Ardesia\Support\Translator`. `APP_LOCALE` is the language of the application, and a text that is missing there is read from the English file.

## Small tools

- `Ardesia\Support\Clock::now()` is the current time, and a test can stop it or move it.
- `Ardesia\Support\Collection` is an immutable list with `map`, `filter`, `groupBy`, `sortBy`, `sum` and the others you expect.
- `Ardesia\Support\Str` has `slug`, `snake`, `camel`, `limit`, `random`; `Uuid::v7()` makes an identifier that sorts by time.
- `Ardesia\Security\Encrypter` encrypts a text with the key of the application.
