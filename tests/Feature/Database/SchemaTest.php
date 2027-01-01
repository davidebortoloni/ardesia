<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Database;

use Ardesia\Database\Driver;
use Ardesia\Database\Migrations\Migrator;
use Ardesia\Database\QueryException;
use Ardesia\Database\Schema\OnDelete;
use Ardesia\Database\Schema\Schema;
use Ardesia\Database\Schema\Table;
use PHPUnit\Framework\Attributes\Test;

final class SchemaTest extends DatabaseTestCase
{
    private Schema $schema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->schema = new Schema($this->connection());
        $this->schema->dropAll();
    }

    #[Test]
    public function every_type_is_created_with_its_default(): void
    {
        $this->schema->create('things', function (Table $table): void {
            $table->id();
            $table->string('name', 50)->default("it's \\ here")->comment("the thing's name");
            $table->char('code', 3)->nullable();
            $table->text('body')->nullable();
            $table->integer('count')->default(3);
            $table->decimal('price', 8, 2)->default('1.50');
            $table->double('ratio')->default(0.5);
            $table->boolean('active')->default(true);
            $table->json('data')->nullable();
            $table->uuid('token')->nullable()->unique();
            $table->date('day')->nullable();
            $table->time('hour')->nullable();
            $table->binary('file')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['count', 'name']);
        });
        $this->database->table('things')->insert(['data' => '{"a":1}']);
        $row = $this->database->table('things')->firstOrFail();

        self::assertSame("it's \\ here", $row['name']);
        self::assertSame(3, $row['count']);
        self::assertEquals(1.5, $row['price']);
        self::assertEquals(0.5, $row['ratio']);
        self::assertEquals(1, $row['active']);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $row['created_at']);
        self::assertNull($row['deleted_at']);
    }

    #[Test]
    public function foreign_keys_are_enforced(): void
    {
        $this->schema->create('authors', fn (Table $table) => $table->id() && false);
        $this->schema->create('books', function (Table $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained(onDelete: OnDelete::Cascade);
        });
        $author = $this->database->table('authors')->insertGetId(['id' => 7]);
        $this->database->table('books')->insert(['author_id' => 7]);
        $this->database->table('authors')->delete();

        self::assertSame(0, $this->database->table('books')->count());
        $this->expectException(QueryException::class);
        $this->database->table('books')->insert(['author_id' => 99]);
    }

    #[Test]
    public function a_table_can_change(): void
    {
        $this->schema->create('notes', function (Table $table): void {
            $table->id();
            $table->string('title');
            $table->string('old')->nullable();
            $table->index('title');
        });
        $this->schema->table('notes', function (Table $table): void {
            $table->dropIndex(['title']);
            $table->renameColumn('title', 'name');
            $table->dropColumn('old');
            $table->integer('position')->default(0)->index();
        });

        self::assertSame(['id', 'name', 'position'], $this->schema->columns('notes'));
        self::assertTrue($this->schema->hasColumn('notes', 'position'));

        $this->schema->rename('notes', 'pages');
        self::assertSame(['pages'], $this->schema->tables());
    }

    #[Test]
    public function a_column_can_change_type(): void
    {
        if ($this->connection()->driver() === Driver::Sqlite) {
            $this->expectException(\LogicException::class);
        }

        $this->schema->create('notes', fn (Table $table) => $table->string('amount')->default('1') && false);
        $this->database->table('notes')->insert(['amount' => '42']);
        $this->schema->table('notes', fn (Table $table) => $table->integer('amount')->nullable()->change() && false);

        self::assertSame(42, $this->database->table('notes')->value('amount'));
    }

    #[Test]
    public function long_index_names_stay_valid_and_different(): void
    {
        $table = new Table(str_repeat('long_', 12).'table');
        $first = $table->indexName('index', ['first']);

        self::assertLessThanOrEqual(63, strlen($first));
        self::assertNotSame($first, $table->indexName('index', ['second']));
    }

    #[Test]
    public function migrations_run_once_and_roll_back_by_batch(): void
    {
        $directory = sys_get_temp_dir().'/ardesia-migrations-'.bin2hex(random_bytes(4));
        mkdir($directory);

        try {
            $this->migration($directory, '2027_01_01_000001_create_alpha', 'alpha');
            $migrator = new Migrator($this->connection(), [$directory]);

            self::assertSame(['2027_01_01_000001_create_alpha'], $migrator->run());
            self::assertSame([], $migrator->run());

            $this->migration($directory, '2027_01_01_000002_create_beta', 'beta');
            self::assertSame(['2027_01_01_000001_create_alpha' => 1, '2027_01_01_000002_create_beta' => null], $migrator->status());
            self::assertSame(['2027_01_01_000002_create_beta'], $migrator->run());

            self::assertSame(['2027_01_01_000002_create_beta'], $migrator->rollback());
            self::assertSame(['alpha', 'migrations'], $this->schema->tables());
            self::assertCount(2, $migrator->fresh());
            self::assertSame(['alpha', 'beta', 'migrations'], $this->schema->tables());
        } finally {
            array_map(unlink(...), glob($directory.'/*') ?: []);
            rmdir($directory);
        }
    }

    private function migration(string $directory, string $name, string $table): void
    {
        file_put_contents("{$directory}/{$name}.php", <<<PHP
            <?php

            use Ardesia\Database\Migrations\Migration;
            use Ardesia\Database\Schema\Schema;
            use Ardesia\Database\Schema\Table;

            return new class implements Migration {
                public function up(Schema \$schema): void
                {
                    \$schema->create('{$table}', function (Table \$table): void {
                        \$table->id();
                    });
                }

                public function down(Schema \$schema): void
                {
                    \$schema->drop('{$table}');
                }
            };
            PHP);
    }
}
