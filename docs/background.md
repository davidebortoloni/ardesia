# Events, jobs and schedule

## Events

An event is a plain object that says what happened:

```php
<?php

namespace App\Events;

use App\Models\Order;

final readonly class OrderPaid
{
    public function __construct(public Order $order)
    {
    }
}
```

Who dispatches it does not know who listens:

```php
<?php

use App\Events\OrderPaid;
use App\Models\Order;
use Ardesia\Events\Events;

final readonly class Checkout
{
    public function __construct(private Events $events)
    {
    }

    public function paid(Order $order): void
    {
        $order->update(isPaid: true);
        $this->events->dispatch(new OrderPaid($order));
    }
}
```

A listener is connected to an event by the type of the first parameter of its `handle()` method. The other parameters are services:

```php
<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Mail\Receipt;
use Ardesia\Mail\Mailer;
use Ardesia\Queue\Queued;

#[Queued]
final readonly class SendReceipt
{
    public function handle(OrderPaid $event, Mailer $mailer): void
    {
        $mailer->send(new Receipt($event->order), $event->order->email);
    }
}
```

With `#[Queued]` it runs in a worker. Without it, it runs at once. Add the class to `->listeners(SendReceipt::class)` in `bootstrap/app.php`.

## Jobs

Work that the visitor should not wait for:

```php
<?php

namespace App\Jobs;

use App\Models\Order;
use Ardesia\Files\Files;
use Ardesia\Queue\Job;
use Ardesia\Queue\Queued;

#[Queued(queue: 'documents', tries: 5, backoff: [10, 60, 600], timeout: 120)]
final readonly class PrintInvoice implements Job
{
    public function __construct(public Order $order, public bool $withTerms = false)
    {
    }

    public function handle(Files $files): void
    {
        $files->disk()->write("invoices/{$this->order->id}.txt", "Order {$this->order->id}");
    }
}
```

```php
<?php

use App\Jobs\PrintInvoice;
use App\Models\Order;
use Ardesia\Queue\Queue;

function paid(Order $order, Queue $queue): void
{
    $queue->push(new PrintInvoice($order));
    $queue->push(new PrintInvoice($order, withTerms: true), delay: 3600);
}
```

The constructor takes the data and `handle()` takes the services. In the queue a job is JSON with the values of its constructor: numbers, texts, arrays, enums, dates, small objects made of these, and models, of which only the key is stored. A model is read again when the job runs, and if its row is gone the job ends quietly.

A job pushed inside a database transaction leaves when the transaction is confirmed. If it is undone, the job never existed.

`QUEUE_DRIVER=sync` runs the jobs at once, which is comfortable while developing. `database` keeps them in a table, and needs at least one worker:

```shell
php ardesia queue:work
php ardesia queue:work --queue=urgent,default,documents
```

| Command | What it does |
| --- | --- |
| `queue:work` | Runs the jobs. It finishes the current one when it is asked to stop. |
| `queue:restart` | Tells the workers to stop after their job, to load the new code after a release |
| `queue:failed` | Lists the jobs that failed for good |
| `queue:retry 12 15` | Puts them back in the queue. Without numbers, all of them. |
| `queue:forget` | Deletes them |

A job that fails is tried again after the seconds in `backoff`. The time limit needs the `pcntl` extension. A job can run twice if a server dies in the middle of it, so write it in a way that the second time does no harm.

## Schedule

In `bootstrap/app.php`:

```php
<?php

use App\Jobs\SendReport;
use Ardesia\Database\Database;
use Ardesia\Foundation\Application;
use Ardesia\Schedule\Schedule;
use Ardesia\Schedule\Weekday;

return Application::configure(dirname(__DIR__))
    ->schedule(static function (Schedule $schedule): void {
        $schedule->command('orders:import --quiet')->everyMinutes(10)->withoutOverlapping();
        $schedule->job(new SendReport())->weekly(Weekday::Monday, '08:00')->timezone('Europe/Rome');
        $schedule->call('clean old carts', static function (Database $database): void {
            $database->table('carts')->where('updated_at', '<', new DateTimeImmutable('-30 days'))->delete();
        })->daily('03:00');
    })
    ->create();
```

One line in cron starts what is due:

```
* * * * * cd /srv/shop && php ardesia schedule:run
```

While developing, `php ardesia schedule:work` does the same without cron. `schedule:list` shows the next time of each task. With more than one server and a shared cache (`redis` or `database`), each task runs on one of them only.
