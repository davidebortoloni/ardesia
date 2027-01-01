<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Models;

use Ardesia\Models\BelongsTo;
use Ardesia\Models\BelongsToMany;
use Ardesia\Models\Column;
use Ardesia\Models\Computed;
use Ardesia\Models\DateFormat;
use Ardesia\Models\HasMany;
use Ardesia\Models\HasOne;
use Ardesia\Models\Hidden;
use Ardesia\Models\Model;
use Ardesia\Models\SoftDeletes;
use Ardesia\Models\Table;
use Ardesia\Support\Collection;
use DateTimeImmutable;

enum Mood: string
{
    case Calm = 'calm';
    case Loud = 'loud';
}

final class Author extends Model
{
    public int $id;

    public string $name;

    public Mood $mood = Mood::Calm;

    public bool $active;

    /** @var array<string, mixed> */
    public array $settings = [];

    #[Hidden]
    public string $secret = '';

    public private(set) bool $isAdmin = false;

    #[DateFormat('Y-m-d')]
    public ?DateTimeImmutable $birthday = null;

    public DateTimeImmutable $createdAt;

    public DateTimeImmutable $updatedAt;

    #[Computed]
    public int $booksCount;

    /** @var Collection<int, Book> */
    #[HasMany(Book::class)]
    public Collection $books;

    #[HasOne]
    public ?Desk $desk;

    public string $label {
        get => "{$this->name} ({$this->mood->value})";
    }
}

final class Desk extends Model
{
    public int $id;

    public int $authorId;

    public string $place;
}

#[SoftDeletes]
final class Book extends Model
{
    public int $id;

    public string $title { set => trim($value); }

    #[Column('author_id')]
    public int $writerId;

    public int $sold = 0;

    public ?DateTimeImmutable $deletedAt = null;

    #[BelongsTo('author_id')]
    public Author $writer;

    /** @var Collection<int, Tag> */
    #[BelongsToMany(Tag::class, with: ['position'])]
    public Collection $tags;
}

#[Table('labels')]
final class Tag extends Model
{
    public string $id;

    public string $name;

    /** @var Collection<int, Book> */
    #[BelongsToMany(Book::class)]
    public Collection $books;
}
