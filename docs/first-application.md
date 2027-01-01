# A first application

A blog with a list of posts, a page for each post and a form to write a new one. Only who is logged in can write.

## What you need

- PHP 8.5 with the extensions `mbstring`, `openssl`, `pdo` and `curl`, plus `pdo_sqlite` for the database of this page
- [Composer](https://getcomposer.org)

## Create it

Ardesia is not on Packagist yet, so it is installed from its repository:

```shell
git clone https://github.com/davidebortoloni/ardesia
composer install --working-dir=ardesia
php ardesia/bin/ardesia new blog --login
cd blog
php ardesia serve
```

`new` copies a small application, writes the `.env` file with a new secret key, installs the packages and creates the tables in a SQLite file. With `--login` it also adds the pages to sign up, log in and choose a new password. They are normal files of your application: change them as you like.

Open http://127.0.0.1:8000 to see it.

## The table

```shell
php ardesia make:model Post -m
```

This writes two files, the model and the migration that creates its table. Open the one in `database/migrations` and describe the columns:

```php database/migrations/2027_01_02_000000_create_posts_table.php
<?php

declare(strict_types=1);

use Ardesia\Database\Migrations\Migration;
use Ardesia\Database\Schema\OnDelete;
use Ardesia\Database\Schema\Schema;
use Ardesia\Database\Schema\Table;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->create('posts', static function (Table $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained(onDelete: OnDelete::Cascade);
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(Schema $schema): void
    {
        $schema->drop('posts');
    }
};
```

Then run `php ardesia migrate`.

## The model

The columns are properties with a type. `app/Models/Post.php`:

```php app/Models/Post.php
<?php

declare(strict_types=1);

namespace App\Models;

use Ardesia\Models\BelongsTo;
use Ardesia\Models\Model;
use Ardesia\Support\Str;
use DateTimeImmutable;

final class Post extends Model
{
    public int $id;

    public string $title {
        set {
            $this->title = $value;
            $this->slug ??= Str::slug($value).'-'.strtolower(Str::random(6));
        }
    }

    public string $slug;

    public string $body;

    #[BelongsTo]
    public User $user;

    public DateTimeImmutable $createdAt;

    public DateTimeImmutable $updatedAt;
}
```

`title` is a [property hook](https://www.php.net/manual/en/language.oop5.property-hooks.php) of PHP: the first time a post gets a title it also gets its slug. `#[BelongsTo]` connects the post to its author through the column `user_id`.

## What the form sends

`app/Requests/NewPost.php` says what a valid form contains:

```php app/Requests/NewPost.php
<?php

declare(strict_types=1);

namespace App\Requests;

use Ardesia\Validation\Data;
use Ardesia\Validation\Length;

final readonly class NewPost extends Data
{
    public function __construct(
        #[Length(max: 120)]
        public string $title,
        #[Length(min: 20)]
        public string $body,
    ) {
    }
}
```

## The controller

```php app/Controllers/PostController.php
<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Post;
use App\Models\User;
use App\Requests\NewPost;
use Ardesia\Auth\CurrentUser;
use Ardesia\Http\Response;
use Ardesia\Pagination\PageRequest;
use Ardesia\Routing\UrlGenerator;
use Ardesia\View\View;

final readonly class PostController
{
    public function index(PageRequest $page): View
    {
        return new View('posts.index', posts: Post::query()->with('user')->latest()->paginate($page->size(10)));
    }

    public function show(Post $post): View
    {
        return new View('posts.show', post: $post);
    }

    public function create(): View
    {
        return new View('posts.create');
    }

    public function store(NewPost $data, #[CurrentUser] User $user, UrlGenerator $urls): Response
    {
        $post = Post::create(...$data->toArray(), user: $user);

        return Response::redirect($urls->route('posts.show', ['post' => $post]));
    }
}
```

Each method asks for what it needs in its parameters. `NewPost` arrives already checked: when something is wrong the method never runs, and the browser goes back to the form with the messages.

## The routes

In `routes/web.php`, next to the ones that are already there:

```php
<?php

use App\Controllers\PostController;

$route->get('/posts', [PostController::class, 'index'])->name('posts.index');
$route->get('/posts/{post:slug}', [PostController::class, 'show'])->name('posts.show');
```

And inside the group that has the `Authenticate` middleware:

```php
<?php

use App\Controllers\PostController;

$route->get('/write', [PostController::class, 'create'])->name('posts.create');
$route->post('/write', [PostController::class, 'store']);
```

`{post:slug}` looks for the post with that slug and answers 404 when there is none. `php ardesia route:list` shows every address of the application.

## The pages

`views/posts/index.chalk.php`:

```chalk views/posts/index.chalk.php
@use(Ardesia\Pagination\Page)
@props(Page $posts)

<x-layout title="Posts">
    <h1>Posts</h1>

    @forelse ($posts as $post)
    <article>
        <h2><a href="@route('posts.show', post: $post)">{{ $post->title }}</a></h2>
        <p class="quiet">{{ $post->user->name }}, {{ $post->createdAt->format('j F Y') }}</p>
    </article>
    @empty
    <p>Nothing here yet.</p>
    @endforelse

    <x-pagination :page="$posts" />

    @auth
    <p><a href="@route('posts.create')">Write a post</a></p>
    @endauth
</x-layout>
```

`views/posts/show.chalk.php`:

```chalk views/posts/show.chalk.php
@use(App\Models\Post)
@props(Post $post)

<x-layout :title="$post->title">
    <h1>{{ $post->title }}</h1>
    <p class="quiet">{{ $post->user->name }}, {{ $post->createdAt->format('j F Y') }}</p>

    @foreach (explode("\n\n", $post->body) as $paragraph)
    <p>{{ $paragraph }}</p>
    @endforeach
</x-layout>
```

`views/posts/create.chalk.php`:

```chalk views/posts/create.chalk.php
<x-layout title="Write a post" narrow>
    <h1>Write a post</h1>
    <form method="post">
        <x-field name="title" label="Title" autofocus />
        <label>
            Text
            <textarea name="body" rows="12" required>{{ $view->old('body') }}</textarea>
            @error('body')
            <span class="error">{{ $message }}</span>
            @enderror
        </label>
        <button>Publish</button>
    </form>
</x-layout>
```

`<x-layout>` and `<x-field>` are the files in `views/components`. What is between `{{ }}` is escaped, so a title with HTML in it is harmless.

Sign up, open `/write` and publish something.

## A test

```php tests/Feature/PostTest.php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Post;
use Ardesia\Testing\CleanDatabase;
use Database\Factories\UserFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PostTest extends TestCase
{
    use CleanDatabase;

    #[Test]
    public function a_user_publishes_a_post(): void
    {
        $ada = new UserFactory()->create(name: 'Ada');
        $this->get('/write')->assertRedirect('/login');

        $this->actingAs($ada)->post('/write', ['title' => 'A clean slate', 'body' => 'The first post of this blog.'])->assertRedirect();

        $this->assertStored(Post::class, title: 'A clean slate', user: $ada);
        $this->get('/posts')->assertSee('A clean slate')->assertSee('Ada');
    }

    #[Test]
    public function a_short_text_is_refused(): void
    {
        $this->actingAs(new UserFactory()->create())->post('/write', ['title' => 'Hm', 'body' => 'Too short'])->assertInvalid('body');
    }
}
```

`composer check` runs PHPStan and the tests. The tests use a database in memory, which starts empty every time.

## Where to go from here

- [How an application is made](structure.md) explains what happens between a request and its answer.
- [Views](views.md) has the rest of the template language.
- [Going online](production.md) is about the server.
