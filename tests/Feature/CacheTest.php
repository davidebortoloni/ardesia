<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature;

use Ardesia\Cache\Cache;
use Ardesia\Cache\DatabaseStore;
use Ardesia\Cache\FileStore;
use Ardesia\Cache\MemoryStore;
use Ardesia\Cache\RateLimiter;
use Ardesia\Cache\Store;
use Ardesia\Database\Schema\Schema;
use Ardesia\Database\Schema\Table;
use Ardesia\Support\Clock;
use Ardesia\Tests\Feature\Database\DatabaseTestCase;
use Ardesia\Tests\Support\TemporaryFolder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

final class CacheTest extends DatabaseTestCase
{
    private TemporaryFolder $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = new TemporaryFolder();
        Clock::freeze();
    }

    protected function tearDown(): void
    {
        Clock::unfreeze();
        $this->folder->delete();
        parent::tearDown();
    }

    private function store(string $kind): Store
    {
        if ($kind === 'database') {
            $schema = new Schema($this->connection());
            $schema->dropIfExists('cache');
            $schema->create('cache', function (Table $table): void {
                $table->string('key')->primary();
                $table->text('value');
                $table->bigInteger('expires_at')->nullable();
            });
        }

        return match ($kind) {
            'file' => new FileStore($this->folder->path.'/cache'),
            'database' => new DatabaseStore($this->database),
            default => new MemoryStore(),
        };
    }

    #[Test]
    #[TestWith(['memory'])]
    #[TestWith(['file'])]
    #[TestWith(['database'])]
    public function values_live_for_their_time(string $kind): void
    {
        $cache = new Cache($this->store($kind));
        $cache->put('list', ['a' => 1.0, 'b' => null], 60);
        $cache->put('forever', false);

        self::assertSame(['a' => 1.0, 'b' => null], $cache->get('list'));
        self::assertFalse($cache->add('list', 'other', 60));
        Clock::travel('+61 seconds');
        self::assertNull($cache->get('list'));
        self::assertFalse($cache->get('forever', 'default'));
        self::assertTrue($cache->add('list', 'other', 60));
        self::assertSame('other', $cache->pull('list'));
        self::assertFalse($cache->has('list'));
        $cache->flush();
        self::assertFalse($cache->has('forever'));
    }

    #[Test]
    public function a_cached_null_is_not_computed_again(): void
    {
        $cache = new Cache(new MemoryStore());
        $runs = 0;
        $compute = function () use (&$runs): null {
            $runs++;

            return null;
        };
        $cache->remember('nothing', 60, $compute);
        $cache->remember('nothing', 60, $compute);

        self::assertSame(1, $runs);
    }

    #[Test]
    #[TestWith(['memory'])]
    #[TestWith(['file'])]
    #[TestWith(['database'])]
    public function counters_keep_their_first_expiry(string $kind): void
    {
        $cache = new Cache($this->store($kind));
        self::assertSame(1, $cache->increment('visits', 1, 60));
        Clock::travel('+40 seconds');
        self::assertSame(6, $cache->increment('visits', 5, 60));
        Clock::travel('+21 seconds');
        self::assertSame(1, $cache->increment('visits', 1, 60));
    }

    #[Test]
    #[TestWith(['memory'])]
    #[TestWith(['file'])]
    #[TestWith(['database'])]
    public function a_lock_belongs_to_one_owner(string $kind): void
    {
        $cache = new Cache($this->store($kind));
        $first = $cache->lock('report', 10);
        $second = $cache->lock('report', 10);

        self::assertTrue($first->acquire());
        self::assertFalse($second->acquire());
        self::assertFalse($second->release());
        Clock::travel('+11 seconds');
        self::assertTrue($second->acquire());
        self::assertFalse($first->release());
        self::assertTrue($second->release());
    }

    #[Test]
    public function file_counters_do_not_lose_steps_between_processes(): void
    {
        $code = 'require $argv[1]; $store = new Ardesia\Cache\FileStore($argv[2]); for ($i = 0; $i < 200; $i++) { $store->increment("n", 1, null); }';
        $processes = array_map(fn () => proc_open([PHP_BINARY, '-r', $code, __DIR__.'/../../vendor/autoload.php', $this->folder->path.'/c'], [], $pipes), range(1, 4));
        array_map(proc_close(...), $processes);

        self::assertSame('800', new FileStore($this->folder->path.'/c')->get('n'));
    }

    #[Test]
    public function the_limiter_counts_by_window(): void
    {
        Clock::freeze('2027-01-01 10:00:00');
        $limiter = new RateLimiter(new MemoryStore());

        self::assertSame([1, 0, -1], [$limiter->hit('login', 2, 60), $limiter->hit('login', 2, 60), $limiter->hit('login', 2, 60)]);
        self::assertTrue($limiter->isBlocked('login', 2, 60));
        self::assertSame(1, $limiter->hit('other', 2, 60));
        Clock::travel('+1 minute');
        self::assertSame(1, $limiter->hit('login', 2, 60));
    }
}
