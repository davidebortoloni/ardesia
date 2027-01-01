# Tests

Tests are written with PHPUnit. `php ardesia make:test BookTest` writes one, and `composer test` runs them.

A test starts the application and talks to it as a browser does, without a server in the middle:

```php
<?php

namespace Tests\Feature;

use App\Jobs\PrintInvoice;
use App\Models\Order;
use Ardesia\Http\Method;
use Ardesia\Support\Clock;
use Ardesia\Testing\CleanDatabase;
use Database\Factories\OrderFactory;
use Database\Factories\UserFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OrderTest extends TestCase
{
    use CleanDatabase;

    #[Test]
    public function an_order_is_paid(): void
    {
        $ada = new UserFactory()->create(name: 'Ada');
        $order = new OrderFactory()->create(user: $ada, totalCents: 2500);

        $this->actingAs($ada)->post("/orders/{$order->id}/pay", ['card' => 'test'])->assertRedirect('/orders');

        $this->get('/orders')->assertOk()->assertSee('Paid');
        $this->assertStored(Order::class, id: $order->id, isPaid: true);
        $this->assertMailSent($ada->email, 'Your receipt');
    }

    #[Test]
    public function the_api_lists_the_orders_of_the_year(): void
    {
        Clock::freeze('2027-03-01 10:00');
        new OrderFactory()->many(3);
        Clock::travel('+1 year');

        $this->json(Method::Get, '/api/orders?year=2027')->assertOk()->assertJsonCount(3, 'data');
    }

    #[Test]
    public function the_import_reads_the_other_shop(): void
    {
        $http = $this->fakeHttp(['https://shop.example.com/orders*' => ['orders' => []]]);

        $this->command('orders:import --limit=5')->assertOk()->assertSee('0 orders');

        self::assertCount(1, $http->sent);
    }
}
```

`CleanDatabase` runs the migrations once and then wraps each test in a transaction that is undone at the end. The `phpunit.xml` of the starter application uses SQLite in memory. To test on the database you use in production, write its name there, and give it a database of its own: the tests delete what they find. They refuse to start unless `APP_ENV` is `testing`.

## Factories

A factory knows how to make a model that looks real:

```php
<?php

namespace Database\Factories;

use App\Models\Order;
use Ardesia\Testing\Factory;
use Ardesia\Testing\Fake;

/** @extends Factory<Order> */
final readonly class OrderFactory extends Factory
{
    public function paid(): static
    {
        return $this->with(isPaid: true);
    }

    protected function model(): string
    {
        return Order::class;
    }

    protected function values(Fake $fake): array
    {
        return [
            'user' => new UserFactory(),
            'totalCents' => $fake->number(500, 20_000),
            'note' => $fake->sentence(),
            'number' => static fn (array $values): string => "N-{$values['totalCents']}",
        ];
    }
}
```

`create()` saves the model, `make()` does not, `many(3)` saves three. A value that is another factory makes its model only when it is needed. A function receives the values before it.

`Fake` invents names, texts, numbers and dates. Each test always gets the same ones, so a test that failed fails again until it is fixed.

## What can be checked

| Call | Checks |
| --- | --- |
| `assertOk()`, `assertStatus(201)`, `assertNotFound()`, `assertForbidden()` | The status |
| `assertRedirect('/login')` | Where it goes |
| `assertSee('text')`, `assertDontSee('text')` | The page |
| `assertJson([...])`, `assertJsonCount(3, 'data')`, `json('data.0.id')` | The JSON |
| `assertInvalid('email')` | The fields with an error, in the JSON or in the session |
| `assertStored(Order::class, isPaid: true)`, `assertNotStored(…)` | The database |
| `assertMailSent('ada@example.test')`, `sentMails()` | The mails, with `MAIL_DRIVER=memory` |
| `assertQueued(PrintInvoice::class)` | The jobs, with `QUEUE_DRIVER=memory` |
| `fakeDisk()` | An empty disk, deleted at the end |
| `fakeHttp([...])` | The calls to other servers. One that was not expected is an error. |
