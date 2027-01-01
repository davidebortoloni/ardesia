<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature;

use Ardesia\Auth\Auth;
use Ardesia\Auth\AuthConfig;
use Ardesia\Auth\Authenticatable;
use Ardesia\Config\Env;
use Ardesia\Database\Database;
use Ardesia\Database\DatabaseConfig;
use Ardesia\Database\Driver;
use Ardesia\Files\Files;
use Ardesia\Foundation\Application;
use Ardesia\HttpClient\HttpClient;
use Ardesia\Log\LogConfig;
use Ardesia\Models\BelongsTo;
use Ardesia\Models\Model;
use Ardesia\Queue\Job;
use Ardesia\Queue\Queue;
use Ardesia\Routing\Router;
use Ardesia\Session\StartSession;
use Ardesia\Support\Collection;
use Ardesia\Testing\CleanDatabase;
use Ardesia\Testing\Factory;
use Ardesia\Testing\Fake;
use Ardesia\Testing\TestCase;
use Ardesia\Tests\Support\TemporaryFolder;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

/** The helpers that applications use in their tests, used here as they do. */
final class TestingTest extends TestCase
{
    use CleanDatabase;

    private static ?TemporaryFolder $folder = null;

    private static ?DatabaseConfig $database = null;

    protected function application(): Application
    {
        if (self::$folder === null) {
            self::$folder = new TemporaryFolder();
            self::$folder->write('database/migrations/2027_01_01_000000_create_tables.php', <<<'PHP'
                <?php

                use Ardesia\Database\Migrations\Migration;
                use Ardesia\Database\Schema\Schema;
                use Ardesia\Database\Schema\Table;

                return new class implements Migration {
                    public function up(Schema $schema): void
                    {
                        $schema->create('writers', function (Table $table): void {
                            $table->id();
                            $table->string('name');
                            $table->string('pen_name')->nullable();
                            $table->string('password');
                        });
                        $schema->create('novels', function (Table $table): void {
                            $table->id();
                            $table->foreignId('writer_id')->constrained('writers');
                            $table->string('title');
                            $table->string('slug');
                        });
                    }

                    public function down(Schema $schema): void
                    {
                    }
                };
                PHP);
        }

        self::$database ??= DatabaseConfig::fromEnv(new Env(getenv()));

        return Application::configure(self::$folder->path)
            ->env(new Env(['APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32)), 'APP_URL' => 'https://shop.test', 'SESSION_DRIVER' => 'memory', 'CACHE_DRIVER' => 'memory', 'QUEUE_DRIVER' => 'memory', 'MAIL_DRIVER' => 'memory']))
            ->config(new LogConfig('php://memory'), new AuthConfig(Writer::class), self::$database)
            ->routes(static function (Router $route): void {
                $route->get('/me', static fn (Auth $auth): string => $auth->user() instanceof Writer ? $auth->user()->name : 'nobody');
            }, StartSession::class)
            ->create();
    }

    #[AfterClass]
    public static function deleteFolder(): void
    {
        self::$folder?->delete();
        self::$folder = self::$database = null;
    }

    #[Test]
    public function factories_make_models_with_their_relations(): void
    {
        $novel = new NovelFactory()->create(title: 'Il barone rampante');

        self::assertSame('il-barone-rampante', $novel->slug);
        self::assertGreaterThan(0, $novel->writer->id);
        self::assertSame('Italo', new NovelFactory()->by('Italo')->create()->writer->name);
        $ada = new WriterFactory()->create();
        $novels = new NovelFactory()->many(3, writer: $ada);
        self::assertInstanceOf(Collection::class, $novels);
        self::assertSame([$ada->id], $novels->map(static fn (Novel $novel): int => $novel->writer->id)->unique()->all());
        self::assertSame(5, Novel::query()->count());
        self::assertFalse(isset(new NovelFactory()->make()->id));
    }

    #[Test]
    public function what_a_test_writes_is_gone_in_the_next_one(): void
    {
        self::assertSame(0, Novel::query()->count());
        self::assertSame(0, Writer::query()->count());
        new WriterFactory()->create();
    }

    #[Test]
    public function transactions_work_as_usual_inside_a_test(): void
    {
        $connection = $this->app->container->make(Database::class)->connection();
        $done = [];
        $connection->transaction(static function () use ($connection, &$done): void {
            $connection->afterCommit(static function () use (&$done): void {
                $done[] = 'first';
            });
            new WriterFactory()->create(name: 'kept');
        });

        try {
            $connection->transaction(static function () use ($connection, &$done): void {
                $connection->afterCommit(static function () use (&$done): void {
                    $done[] = 'second';
                });
                new WriterFactory()->create(name: 'lost');

                throw new RuntimeException('stop');
            });
        } catch (RuntimeException) {
        }

        self::assertSame(['first'], $done);
        $this->assertStored(Writer::class, name: 'kept', penName: null);
        $this->assertNotStored(Writer::class, name: 'lost');
        $novel = new NovelFactory()->by('Elsa')->create();
        $this->assertStored(Novel::class, writer: $novel->writer);
        $this->assertNotStored(Novel::class, writer: null);
    }

    #[Test]
    public function a_user_is_logged_in_without_the_page(): void
    {
        $this->get('/me')->assertSee('nobody');
        $this->actingAs(new WriterFactory()->create(name: 'Elsa'))->get('/me')->assertSee('Elsa');
    }

    #[Test]
    public function invented_values_are_the_same_with_the_same_seed(): void
    {
        $fake = new Fake();
        $values = static fn (): array => [$fake->name(), $fake->email(), $fake->text(), $fake->number(), $fake->decimal(1, 2), $fake->slug(), $fake->url(), $fake->phone(), $fake->city(), $fake->boolean(), $fake->caseOf(Driver::class), $fake->date('2026-01-01', '2026-02-01')->format('Y')];
        Fake::seed(7);
        $first = $values();
        Fake::seed(7);

        self::assertSame($first, $values());
        self::assertNotSame($first, $values());
        self::assertSame('2026', $first[11]);
        self::assertNotFalse(filter_var($first[1], FILTER_VALIDATE_EMAIL));
    }

    #[Test]
    public function files_queues_commands_and_other_services_can_be_looked_at(): void
    {
        $disk = $this->fakeDisk('public');
        $this->app->container->make(Files::class)->disk('public')->write('a/b.txt', 'hi');
        self::assertSame('hi', $disk->read('a/b.txt'));

        $this->app->container->scope()->make(Queue::class)->push(new PrintBadge('Ada'));
        self::assertSame('Ada', $this->assertQueued(PrintBadge::class)->name);

        $http = $this->fakeHttp(['api.example.test/*' => ['ok' => true]]);
        self::assertTrue($this->app->container->make(HttpClient::class)->get('https://api.example.test/status')->json('ok'));
        self::assertCount(1, $http->sent);

        $this->command('migrate:status')->assertOk()->assertSee('create_tables');
        $this->command('no-such-command')->assertFailed()->assertSee('no command');
    }
}

final class Writer extends Model implements Authenticatable
{
    public int $id;

    public string $name;

    public ?string $penName = null;

    public string $password;

    public function passwordHash(): string
    {
        return $this->password;
    }
}

final class Novel extends Model
{
    public int $id;

    public string $title;

    public string $slug;

    #[BelongsTo]
    public Writer $writer;
}

/** @extends Factory<Writer> */
final readonly class WriterFactory extends Factory
{
    protected function model(): string
    {
        return Writer::class;
    }

    protected function values(Fake $fake): array
    {
        return ['name' => $fake->name(), 'password' => 'hash'];
    }
}

/** @extends Factory<Novel> */
final readonly class NovelFactory extends Factory
{
    public function by(string $name): static
    {
        return $this->with(writer: new WriterFactory()->with(name: $name));
    }

    protected function model(): string
    {
        return Novel::class;
    }

    protected function values(Fake $fake): array
    {
        return [
            'writer' => new WriterFactory(),
            'title' => $fake->words(),
            'slug' => static fn (array $values): string => strtolower(str_replace(' ', '-', $values['title'])),
        ];
    }
}

final readonly class PrintBadge implements Job
{
    public function __construct(public string $name)
    {
    }

    public function handle(): void
    {
    }
}
