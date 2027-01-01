<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Queue;

use Ardesia\Cache\CacheConfig;
use Ardesia\Cache\CacheDriver;
use Ardesia\Config\Env;
use Ardesia\Console\Output;
use Ardesia\Database\Database;
use Ardesia\Database\Schema\Schema;
use Ardesia\Database\Schema\Table;
use Ardesia\Events\Events;
use Ardesia\Foundation\Application;
use Ardesia\Log\LogConfig;
use Ardesia\Queue\FailedJobs;
use Ardesia\Queue\Payload;
use Ardesia\Queue\Queue;
use Ardesia\Queue\QueueConfig;
use Ardesia\Queue\QueueDriver;
use Ardesia\Queue\QueueStore;
use Ardesia\Queue\Worker;
use Ardesia\Schedule\Schedule;
use Ardesia\Support\Clock;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__.'/jobs.php';

final class QueueTest extends TestCase
{
    private Application $app;

    private Parcel $parcel;

    #[Before]
    protected function start(): void
    {
        Clock::freeze('2027-01-01 10:00:00');
        Journal::$lines = [];
        $this->app = $this->app(QueueDriver::Database);
        $schema = new Schema($this->database()->connection());

        foreach (['jobs', 'failed_jobs', 'parcels'] as $table) {
            $schema->dropIfExists($table);
        }

        $schema->create('parcels', function (Table $table): void {
            $table->id();
            $table->string('label');
        });
        $schema->create('jobs', function (Table $table): void {
            $table->id();
            $table->string('queue');
            $table->longText('payload');
            $table->integer('attempts');
            $table->bigInteger('available_at');
            $table->bigInteger('created_at');
            $table->index(['queue', 'available_at']);
        });
        $schema->create('failed_jobs', function (Table $table): void {
            $table->id();
            $table->string('queue');
            $table->longText('payload');
            $table->longText('error');
            $table->dateTime('failed_at');
        });
        $this->parcel = Parcel::create(label: 'books');
    }

    protected function tearDown(): void
    {
        Clock::unfreeze();
        $this->database()->connection()->disconnect();
    }

    private function app(QueueDriver $driver): Application
    {
        return Application::configure(__DIR__)
            ->env(new Env(getenv()))
            ->config(new LogConfig('php://memory'), new QueueConfig($driver), new CacheConfig(CacheDriver::Memory))
            ->listeners(WriteLater::class, WriteDown::class)
            ->schedule(function (Schedule $schedule): void {
                $schedule->call('count', function (Database $database): void {
                    Journal::$lines[] = 'counted';
                })->daily('10:00')->withoutOverlapping();
                $schedule->call('broken', fn () => throw new RuntimeException('no'))->hourly();
                $schedule->job(new Fail('scheduled'))->hourly();
                $schedule->command('list')->hourly(5);
            })
            ->create();
    }

    private function database(): Database
    {
        return $this->app->container->make(Database::class);
    }

    private function push(object $job, int $delay = 0): void
    {
        $this->app->container->scope()->make(Queue::class)->push($job, delay: $delay);
    }

    private function work(string ...$queues): int
    {
        return $this->app->container->make(Worker::class)->work($queues === [] ? ['default'] : array_values($queues), stopWhenEmpty: true);
    }

    #[Test]
    public function a_job_runs_later_with_the_same_values(): void
    {
        $this->push(new Ship($this->parcel, Size::Large, new DateTimeImmutable('2027-02-03 04:05:06.789 +01:00'), new Address('Forlì'), ['fragile', 'heavy']));
        self::assertSame([], Journal::$lines);
        $this->parcel->label = 'old books';
        $this->parcel->save();

        self::assertSame(1, $this->work());
        self::assertSame(['old books Large 2027-02-03 04:05:06.789000 +01:00 Forlì fragile+heavy'], Journal::$lines);
        self::assertSame(0, $this->app->container->make(QueueStore::class)->size());
    }

    #[Test]
    public function a_job_waits_for_the_transaction(): void
    {
        $job = new Ship($this->parcel, Size::Small, new DateTimeImmutable());
        $this->database()->transaction(function () use ($job): void {
            $this->push($job);
            self::assertSame(0, $this->app->container->make(QueueStore::class)->size());
        });
        self::assertSame(1, $this->app->container->make(QueueStore::class)->size());

        try {
            $this->database()->transaction(function () use ($job): void {
                $this->push($job);

                throw new RuntimeException('undo');
            });
        } catch (RuntimeException) {
        }

        self::assertSame(1, $this->app->container->make(QueueStore::class)->size());
    }

    #[Test]
    public function a_failed_job_waits_and_tries_again(): void
    {
        $this->push(new Fail('the server is down'));

        self::assertSame(1, $this->work('mail'));
        self::assertSame(0, $this->work('mail'));
        Clock::travel('+5 seconds');
        self::assertSame(1, $this->work('mail'));
        $failed = $this->app->container->make(FailedJobs::class);
        self::assertCount(1, $failed->all());
        self::assertStringContainsString('the server is down', (string) $failed->all()[0]['error']);
        self::assertSame(0, $this->app->container->make(QueueStore::class)->size('mail'));

        self::assertSame(1, $failed->retry());
        self::assertSame([], $failed->all());
        self::assertSame(1, $this->app->container->make(QueueStore::class)->size('mail'));
    }

    #[Test]
    public function a_job_that_takes_too_long_is_stopped(): void
    {
        if (! function_exists('pcntl_alarm')) {
            self::markTestSkipped('Needs the pcntl extension.');
        }

        $this->push(new Hang());
        $start = microtime(true);
        $this->work();

        self::assertLessThan(2, microtime(true) - $start);
        self::assertStringContainsString('did not finish in 1 seconds', (string) $this->app->container->make(FailedJobs::class)->all()[0]['error']);
    }

    #[Test]
    public function a_job_that_kills_its_worker_ends_up_with_the_failed_ones(): void
    {
        $this->push(new Fail('never said'));
        $store = $this->app->container->make(QueueStore::class);

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            self::assertSame($attempt, $store->reserve(['mail'], 90)?->attempt);
            self::assertNull($store->reserve(['mail'], 90));
            Clock::travel('+91 seconds');
        }

        $this->work('mail');
        self::assertStringContainsString('never finished', (string) $this->app->container->make(FailedJobs::class)->all()[0]['error']);
    }

    #[Test]
    public function queues_have_an_order_and_jobs_a_delay(): void
    {
        $this->push(new Ship($this->parcel, Size::Small, new DateTimeImmutable('2027-01-01')), 60);
        $this->push(new Fail('first'));
        $store = $this->app->container->make(QueueStore::class);

        self::assertSame('mail', $store->reserve(['mail', 'default'], 90)?->queue);
        self::assertNull($store->reserve(['mail', 'default'], 90));
        Clock::travel('+60 seconds');
        self::assertSame('default', $store->reserve(['mail', 'default'], 90)?->queue);
    }

    #[Test]
    public function a_job_about_something_deleted_disappears(): void
    {
        $this->push(new Ship($this->parcel, Size::Small, new DateTimeImmutable()));
        $this->parcel->delete();

        self::assertSame(1, $this->work());
        self::assertSame([], $this->app->container->make(FailedJobs::class)->all());
    }

    #[Test]
    public function listeners_hear_now_or_later(): void
    {
        $event = $this->app->container->scope()->make(Events::class)->dispatch(new ParcelShipped($this->parcel, 4));

        self::assertSame($this->parcel, $event->parcel);
        self::assertSame(['now books'], Journal::$lines);
        $this->work('mail');
        self::assertSame(['now books', 'later books 4'], Journal::$lines);
    }

    #[Test]
    public function without_a_worker_jobs_run_at_once(): void
    {
        $this->app->container->instance(QueueConfig::class, new QueueConfig(QueueDriver::Sync));
        $this->app->container->scope()->make(Events::class)->dispatch(new ParcelShipped($this->parcel));

        self::assertSame(['later books 1', 'now books'], Journal::$lines);
    }

    #[Test]
    public function only_jobs_can_be_built_from_a_payload(): void
    {
        $this->expectException(LogicException::class);
        Payload::decode('{"job":"ArrayObject","data":{}}');
    }

    #[Test]
    public function many_workers_never_run_the_same_job_twice(): void
    {
        $driver = getenv('DB_DRIVER') ?: 'sqlite';

        if ($driver === 'sqlite') {
            self::markTestSkipped('The database in memory belongs to one process.');
        }

        for ($i = 0; $i < 60; $i++) {
            $this->app->container->make(QueueStore::class)->push('many', "job {$i}");
        }

        $code = <<<'PHP'
            require $argv[1];
            $env = new Ardesia\Config\Env(getenv());
            $store = new Ardesia\Queue\DatabaseStore(new Ardesia\Database\Database(Ardesia\Database\DatabaseConfig::fromEnv($env)));
            Ardesia\Support\Clock::freeze('2027-01-01 10:00:00');
            while ($job = $store->reserve(['many'], 90)) { echo $job->payload, "\n"; $store->delete($job); }
            PHP;
        $pipes = [];
        $processes = [];

        for ($i = 0; $i < 4; $i++) {
            $processes[] = proc_open([PHP_BINARY, '-r', $code, __DIR__.'/../../../vendor/autoload.php'], [1 => ['pipe', 'w']], $pipes[$i]);
        }

        $done = array_merge(...array_map(static fn (array $pipe): array => array_filter(explode("\n", (string) stream_get_contents($pipe[1]))), $pipes));
        array_map(proc_close(...), $processes);

        self::assertCount(60, $done);
        self::assertCount(60, array_unique($done));
    }

    #[Test]
    public function the_schedule_runs_what_is_due_once(): void
    {
        $screen = fopen('php://memory', 'w+');
        assert($screen !== false);
        $output = new Output($screen, colors: false);

        self::assertSame(1, $this->app->console(['schedule:run'], $output));
        self::assertSame(0, $this->app->console(['schedule:run'], $output));
        self::assertSame(['counted'], Journal::$lines);
        self::assertSame(1, $this->app->container->make(QueueStore::class)->size('mail'));
        $this->app->console(['schedule:list'], $output);
        rewind($screen);
        $text = (string) stream_get_contents($screen);
        self::assertStringContainsString('broken: no', $text);
        self::assertMatchesRegularExpression('/0 10 \* \* \*\s+count\s+2027-01-02 10:00/', $text);
        self::assertSame(0, $this->app->console(['queue:work', '--queue=mail', '--max=1'], $output));
        rewind($screen);
        self::assertStringContainsString('Fail, attempt 1: scheduled', (string) stream_get_contents($screen));
    }
}
