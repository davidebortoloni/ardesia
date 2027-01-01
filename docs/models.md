# Models

A model is a row of a table as an object. Every public property is a column.

```php
<?php

namespace App\Models;

use Ardesia\Auth\Policy;
use Ardesia\Models\BelongsTo;
use Ardesia\Models\BelongsToMany;
use Ardesia\Models\Computed;
use Ardesia\Models\DateFormat;
use Ardesia\Models\HasMany;
use Ardesia\Models\Hidden;
use Ardesia\Models\Model;
use Ardesia\Models\SoftDeletes;
use Ardesia\Support\Collection;
use DateTimeImmutable;

enum Cover: string
{
    case Hard = 'hard';
    case Soft = 'soft';
}

#[SoftDeletes]
#[Policy(BookPolicy::class)]
final class Book extends Model
{
    public int $id;

    public string $title { set => trim($value); }

    public Cover $cover = Cover::Soft;

    /** @var array<string, mixed> a JSON column */
    public array $details = [];

    #[DateFormat('Y-m-d')]
    public ?DateTimeImmutable $printedOn = null;

    #[Hidden]
    public int $costCents = 0;

    /** Only the model itself can change it. */
    public private(set) bool $isApproved = false;

    #[BelongsTo]
    public Author $author;

    /** @var Collection<int, Review> */
    #[HasMany(Review::class)]
    public Collection $reviews;

    /** @var Collection<int, Tag> */
    #[BelongsToMany(Tag::class)]
    public Collection $tags;

    #[Computed]
    public int $reviewsCount;

    public DateTimeImmutable $createdAt;

    public DateTimeImmutable $updatedAt;

    public ?DateTimeImmutable $deletedAt = null;

    public string $label {
        get => "{$this->title}, {$this->author->name}";
    }

    public function approve(): void
    {
        $this->isApproved = true;
        $this->save();
    }
}
```

- `$printedOn` is the column `printed_on`. `#[Column('name')]` gives another name.
- The table is the plural of the class in `snake_case`, here `books`. `#[Table('name')]` gives another name.
- A property with only a `get` hook is computed: it is in the JSON and is never written.
- `#[Hidden]` keeps a property out of the JSON.
- `createdAt` and `updatedAt` fill themselves.
- A key typed as `string` is a UUID, made by PHP before the row is saved.

## Reading and writing

```php
<?php

use App\Models\Author;
use App\Models\Book;

function examples(Author $author): void
{
    $book = Book::create(title: 'The Path to the Nest of Spiders', author: $author);
    $book->title = 'The Path to the Spiders\' Nests';
    $book->save();

    $book->update(title: 'Invisible Cities', details: ['pages' => 176]);
    $book->delete();

    $one = Book::find(12);
    $sure = Book::findOrFail(12); // or a 404
    $latest = Book::query()->where('cover', 'hard')->latest()->limit(5)->get();
    $found = Book::query()->firstOrCreate(['title' => 'Marcovaldo'], ['author' => $author]);
    $same = Book::query()->whereMatches(author: $author, isApproved: true)->get();
}
```

`create()` and `update()` take the names of the properties, so PHPStan and your editor check them, and a name that does not exist is an error. A property with a `private(set)` cannot be set from there: this is what stops a form from making somebody an administrator.

`save()` writes only the columns that changed. `changes()` lists them.

Queries use the names of the columns, as everywhere in SQL. Only `whereMatches`, `firstOrCreate` and `updateOrCreate` take the names of the properties, and accept another model in the place of its key. All the methods of the [query builder](database.md#queries) work here too.

## Relations

| Attribute | The key is |
| --- | --- |
| `#[BelongsTo]` on `public Author $author` | `author_id` in this table |
| `#[HasOne]` on `public ?Preview $preview` | `book_id` in the other table |
| `#[HasMany(Review::class)]` on a `Collection` | `book_id` in the other table |
| `#[BelongsToMany(Tag::class)]` on a `Collection` | In a third table, `book_tag` |

Read the property and the relation loads itself. When the models come from the same query it loads once for all of them, so a list of fifty books and their authors takes two queries, not fifty-one:

```php
<?php

use App\Models\Book;
use Ardesia\Models\ModelQuery;

foreach (Book::query()->limit(50)->get() as $book) {
    echo $book->author->name;
}

// Loaded ahead, nested, filtered, counted.
$books = Book::query()
    ->with('author', 'reviews.user')
    ->with(tags: static fn (ModelQuery $tags) => $tags->where('is_public', true))
    ->withCount('reviews')
    ->whereHas('reviews', static fn (ModelQuery $reviews) => $reviews->where('stars', '>', 3))
    ->get();
```

To write:

```php
<?php

use App\Models\Author;
use App\Models\Book;

function relations(Book $book, Author $other): void
{
    $book->author = $other;
    $book->save();

    $book->related('reviews')->where('stars', 1)->count();

    $book->links('tags')->attach([3, 8]);
    $book->links('tags')->sync([3, 5]);
    $book->links('tags')->detach();
}
```

Columns of the third table come with `#[BelongsToMany(Tag::class, with: ['position'])]` and are read as `$tag->extra('pivot_position')`.

## Deleting

With `#[SoftDeletes]` a delete only fills `deleted_at`, and queries skip those rows. `withDeleted()` includes them, `onlyDeleted()` shows only them, `restore()` brings one back and `forceDelete()` removes it.

## JSON

A model returned by a controller becomes JSON: its columns, its computed properties and the relations that are already loaded. When the answer of an API must not follow the table, return an array or a small class of your own.
