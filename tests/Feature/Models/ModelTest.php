<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Models;

use Ardesia\Container\Container;
use Ardesia\Database\Query\RecordNotFound;
use Ardesia\Database\Schema\Schema;
use Ardesia\Database\Schema\Table;
use Ardesia\Models\Model;
use Ardesia\Models\ModelException;
use Ardesia\Models\ModelQuery;
use Ardesia\Pagination\PageRequest;
use Ardesia\Support\Clock;
use Ardesia\Support\Collection;
use Ardesia\Support\Uuid;
use Ardesia\Tests\Feature\Database\DatabaseTestCase;
use DateTimeImmutable;
use Error;
use PHPUnit\Framework\Attributes\Test;

require_once __DIR__.'/models.php';

final class ModelTest extends DatabaseTestCase
{
    private int $queries = 0;

    private Author $anna;

    private Author $bruno;

    protected function setUp(): void
    {
        parent::setUp();
        $schema = new Schema($this->connection());
        $schema->dropAll();
        $schema->create('authors', function (Table $table): void {
            $table->id();
            $table->string('name');
            $table->string('mood');
            $table->boolean('active')->default(true);
            $table->json('settings');
            $table->string('secret');
            $table->boolean('is_admin')->default(false);
            $table->date('birthday')->nullable();
            $table->timestamps();
        });
        $schema->create('desks', function (Table $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained();
            $table->string('place');
        });
        $schema->create('books', function (Table $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained();
            $table->string('title');
            $table->integer('sold');
            $table->softDeletes();
        });
        $schema->create('labels', function (Table $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
        });
        $schema->create('book_tag', function (Table $table): void {
            $table->foreignId('book_id');
            $table->uuid('tag_id');
            $table->integer('position')->default(0);
            $table->primary(['book_id', 'tag_id']);
        });
        Model::useDatabase($this->database);
        Clock::freeze('2027-01-01 10:00:00');

        $this->anna = Author::create(name: 'Anna', settings: ['sizes' => [1, 2], 'theme' => 'dark'], secret: 'x', birthday: new DateTimeImmutable('1990-05-17'));
        $this->bruno = Author::create(name: 'Bruno', mood: Mood::Loud);
        Book::create(title: ' Slate ', writer: $this->anna, sold: 5);
        Book::create(title: 'Chalk', writer: $this->anna, sold: 9);
        Book::create(title: 'Board', writerId: $this->bruno->id);
        $this->connection()->listen(function (): void {
            $this->queries++;
        });
    }

    protected function tearDown(): void
    {
        Clock::unfreeze();
        parent::tearDown();
    }

    #[Test]
    public function values_come_back_with_their_types(): void
    {
        $anna = Author::findOrFail($this->anna->id);

        self::assertSame(Mood::Calm, $anna->mood);
        self::assertTrue($anna->active);
        self::assertSame(['sizes' => [1, 2], 'theme' => 'dark'], $anna->settings);
        self::assertSame('1990-05-17', $anna->birthday?->format('Y-m-d'));
        self::assertEquals(new DateTimeImmutable('2027-01-01 10:00:00 UTC'), $anna->createdAt);
        self::assertSame([], $anna->changes());
    }

    #[Test]
    public function after_a_save_every_property_has_its_value(): void
    {
        self::assertTrue($this->bruno->active);
        self::assertSame(1, $this->anna->id);
        self::assertTrue($this->anna->isStored());
    }

    #[Test]
    public function only_what_changed_is_written(): void
    {
        Clock::travel('+1 hour');
        $anna = Author::findOrFail(1);
        $anna->save();
        self::assertSame(1, $this->queries);

        $anna->settings = ['theme' => 'light'];
        self::assertSame(['settings' => '{"theme":"light"}'], $anna->changes());
        self::assertTrue($anna->isChanged('settings'));
        $anna->save();

        $again = Author::findOrFail(1);
        self::assertSame(['theme' => 'light'], $again->settings);
        self::assertSame('11:00', $again->updatedAt->format('H:i'));
        self::assertSame('10:00', $again->createdAt->format('H:i'));
        self::assertFalse($anna->isChanged());
    }

    #[Test]
    public function a_property_with_a_private_setter_cannot_be_mass_assigned(): void
    {
        $this->expectException(Error::class);

        Author::create(name: 'Eve', isAdmin: true);
    }

    #[Test]
    public function unknown_properties_are_refused(): void
    {
        $this->expectException(ModelException::class);

        Author::create(name: 'Eve', nmae: 'typo');
    }

    #[Test]
    public function json_has_public_properties_except_the_hidden_ones(): void
    {
        self::assertSame(
            '{"id":1,"name":"Anna","mood":"calm","active":true,"settings":{"sizes":[1,2],"theme":"dark"},"is_admin":false,"birthday":"1990-05-17",'
            .'"created_at":"2027-01-01T10:00:00.000000Z","updated_at":"2027-01-01T10:00:00.000000Z","label":"Anna (calm)"}',
            json_encode(Author::find(1)),
        );
    }

    #[Test]
    public function a_relation_loads_once_for_the_whole_list(): void
    {
        $names = [];

        foreach (Book::query()->orderBy('id')->get() as $book) {
            $names[] = $book->writer->name;
        }

        self::assertSame(['Anna', 'Anna', 'Bruno'], $names);
        self::assertSame(2, $this->queries);
    }

    #[Test]
    public function nested_relations_also_load_once(): void
    {
        $titles = [];

        foreach (Author::query()->orderBy('id')->get() as $author) {
            foreach ($author->books as $book) {
                $titles[] = $book->title.$book->tags->count();
            }
        }

        self::assertSame(['Slate0', 'Chalk0', 'Board0'], $titles);
        self::assertSame(3, $this->queries);
    }

    #[Test]
    public function relations_can_be_loaded_ahead_and_filtered(): void
    {
        $authors = Author::query()->with('desk', 'books.tags')->with(books: fn (ModelQuery $books) => $books->where('sold', '>', 6))->orderBy('id')->get();

        self::assertSame(4, $this->queries);
        self::assertSame(['Chalk'], $authors[0]->books->pluck('title')->all());
        self::assertNull($authors[0]->desk);
        self::assertFalse(isset($authors[0]->desk));
        self::assertSame(4, $this->queries);
    }

    #[Test]
    public function changing_a_relation_changes_its_key_and_the_other_way_round(): void
    {
        $book = Book::findOrFail(1);
        self::assertSame('Anna', $book->writer->name);

        $book->writer = $this->bruno;
        $book->save();
        self::assertSame(2, Book::findOrFail(1)->writerId);

        $book->writerId = 1;
        $book->save();
        self::assertSame('Anna', $book->writer->name);
    }

    #[Test]
    public function counts_and_existence_use_subqueries(): void
    {
        $authors = Author::query()->withCount('books')->orderBy('id')->get();

        self::assertSame([2, 1], $authors->pluck('booksCount')->all());
        self::assertSame(['Anna'], Author::query()->whereHas('books', fn (ModelQuery $books) => $books->where('sold', '>', 6))->pluck('name')->all());
        self::assertSame(2, Author::query()->whereDoesntHave('books.tags')->count());
        self::assertSame(3, $this->queries);
    }

    #[Test]
    public function a_table_in_the_middle_links_both_sides(): void
    {
        $red = Tag::create(name: 'red');
        $blue = Tag::create(name: 'blue');
        $book = Book::findOrFail(1);
        self::assertTrue(Uuid::isValid($red->id));

        $book->links('tags')->attach([$red], ['position' => 3]);
        self::assertSame(['attached' => [$blue->id], 'detached' => []], $book->links('tags')->sync([$red, $blue]));
        self::assertSame(['blue', 'red'], $book->tags->pluck('name')->sortBy(fn (mixed $name) => $name)->all());
        self::assertSame(3, $book->tags->first(fn (Tag $tag) => $tag->name === 'red')?->extra('pivot_position'));
        self::assertSame(['Slate'], $red->books->pluck('title')->all());

        $book->links('tags')->detach([$red]);
        self::assertSame(['blue'], $book->tags->pluck('name')->all());
    }

    #[Test]
    public function soft_deleted_rows_are_hidden_also_next_to_an_or(): void
    {
        $slate = Book::findOrFail(1);
        $slate->delete();

        self::assertTrue($slate->isDeleted());
        self::assertSame(['Chalk', 'Board'], Book::query()->where('id', 1)->orWhere('id', '>', 0)->orderBy('id')->pluck('title')->all());
        self::assertSame(['Slate'], Book::query()->onlyDeleted()->pluck('title')->all());
        self::assertSame(1, Author::findOrFail(1)->books->count());

        $slate->restore();
        self::assertSame(3, Book::query()->count());

        $slate->forceDelete();
        self::assertSame(2, Book::query()->withDeleted()->count());
    }

    #[Test]
    public function models_are_found_or_created(): void
    {
        self::assertSame(1, Author::query()->firstOrCreate(['name' => 'Anna'])->id);
        self::assertSame(3, Author::query()->firstOrCreate(['name' => 'Carla'], ['mood' => Mood::Loud])->id);
        self::assertSame(Mood::Loud, Author::query()->updateOrCreate(['name' => 'Anna'], ['mood' => Mood::Loud])->mood);
        self::assertSame(1, Book::query()->firstOrCreate(['writer' => $this->anna, 'title' => 'Slate'])->id);
        self::assertSame(['Anna'], Author::query()->whereMatches(mood: Mood::Loud, active: true, name: 'Anna')->pluck('name')->all());
        $this->expectException(RecordNotFound::class);
        Author::findOrFail(99);
    }

    #[Test]
    public function queued_models_travel_as_their_key(): void
    {
        $text = serialize($this->anna);
        Author::query()->whereKey(1)->update(['name' => 'Anna Maria']);

        self::assertStringNotContainsString('Anna', str_replace('Author', '', $text));
        self::assertSame('Anna Maria', unserialize($text)->name);
    }

    #[Test]
    public function routes_find_models_and_refuse_strange_ids(): void
    {
        $container = new Container();

        self::assertSame('Anna', Author::fromRoute('1', null, $container)?->name);
        self::assertSame(2, Author::fromRoute('Bruno', 'name', $container)?->id);
        self::assertNull(Author::fromRoute('1abc', null, $container));
    }

    #[Test]
    public function joins_do_not_mix_the_columns(): void
    {
        $books = Book::query()->join('authors', 'authors.id', '=', 'books.author_id')->where('authors.name', 'Bruno')->get();

        self::assertSame([3], $books->pluck('id')->all());
        self::assertInstanceOf(Collection::class, $books);
    }

    #[Test]
    public function pages_contain_models(): void
    {
        $page = Book::query()->orderBy('id')->paginate(new PageRequest(1, 2));

        self::assertSame(['Slate', 'Chalk'], $page->map(fn (Book $book): string => $book->title)->items);
        self::assertSame(3, $page->total);
    }
}
