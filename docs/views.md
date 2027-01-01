# Views

The pages are written in Chalk, a small language on top of HTML. The files end in `.chalk.php` and live in `views/`. If you know Blade you already know most of it.

A controller returns a view with its data:

```php
<?php

use App\Models\Book;
use Ardesia\View\View;

final readonly class ShelfController
{
    public function show(Book $book): View
    {
        return new View('books.show', book: $book, isNew: true);
    }
}
```

`books.show` is `views/books/show.chalk.php`.

## Writing values

```chalk
<h1>{{ $book->title }}</h1>
<p>{{ $book->author?->name ?? 'Unknown' }}</p>
{!! $book->summaryHtml !!}
{{-- This comment does not reach the browser. --}}
```

`{{ }}` escapes the value. `{!! !!}` prints it as it is: use it only for HTML that your application made.

## Saying what a view needs

`@props` lists the values with their types, as the parameters of a function:

```chalk
@use(App\Models\Book)
@props(Book $book, bool $isNew = false)

<h1>{{ $book->title }}</h1>
```

A missing value, a wrong type or a name that does not exist is an error that points at the line of the template. Without `@props` a view receives whatever is passed to it.

## Conditions and loops

```chalk
@if ($books->isEmpty())
<p>No books.</p>
@elseif ($books->count() === 1)
<p>Only one.</p>
@else
<p>{{ $books->count() }} books.</p>
@endif

@foreach ($books as $book)
<p @class(['first' => $loop->first, 'sold-out' => $book->copies === 0])>{{ $loop->number }}. {{ $book->title }}</p>
@endforeach
```

There are also `@unless`, `@isset`, `@empty`, `@forelse` with `@empty`, `@for`, `@while`, `@break` and `@continue`. The last two accept a condition: `@continue($book->isHidden)`.

`$loop` has `index`, which starts from 0, `number`, which starts from 1, `count`, `first`, `last`, `odd`, `even`, and `parent` for a loop inside another.

## Components

A file in `views/components` is a tag. This is `views/components/card.chalk.php`:

```chalk
@use(Ardesia\View\Html)
@props(string $title, bool $wide = false, ?Html $footer = null)

<section {{ $attributes->merge(['class' => $wide ? 'card wide' : 'card']) }}>
    <h2>{{ $title }}</h2>
    {{ $slot }}
    @if ($footer !== null)
    <footer>{{ $footer }}</footer>
    @endif
</section>
```

And this is how a page uses it:

```chalk
<x-card title="Delivery" :wide="$order->isLarge" id="delivery">
    <p>It arrives on Tuesday.</p>

    <x-slot:footer>
        <a href="@route('orders.show', order: $order)">See the order</a>
    </x-slot:footer>
</x-card>
```

- `title="…"` passes a text, `:wide="…"` passes the result of a PHP expression, `wide` alone passes `true`.
- What the component does not name in its `@props`, here the `id`, ends up in `$attributes`.
- A component in a folder has a dot in its name: `<x-mail.button>` is `components/mail/button.chalk.php`.

A layout is a component too: the page goes in its `$slot`.

## The rest of the page

| Directive | Writes |
| --- | --- |
| `@route('books.show', book: $book)` | The address of a route |
| `@url('/about')` | A whole address, with the host |
| `@asset('app.css')` | A file of `public/`, with a fingerprint: browsers can keep it for a year |
| `@include('books.row', book: $book)` | Another view |
| `@auth`, `@guest` | A block for who is logged in, and for who is not |
| `@can('update', $book)`, `@cannot` | A block for who [has the permission](login.md) |
| `@old('title')` | What the visitor had written in the form |
| `@error('title')` | A block when the field has an error, with its `$message` |
| `@checked(…)`, `@selected(…)`, `@disabled(…)`, `@readonly(…)`, `@required(…)` | The attribute, when the condition is true |
| `@method('DELETE')` | The field that turns a POST into another method |
| `@json($data)` | A value that JavaScript can read, safe inside a `<script>` |
| `@t('cart.title')`, `@choose('cart.items', $count)` | A text in the language of the application |
| `@push('head')`, `@stack('head')` | Something for another place of the page, such as a style of one component |
| `@php … @endphp` | PHP. If it is more than a line, it belongs in a class. |
| `@verbatim … @endverbatim` | Text that Chalk leaves alone |

Forms need no secret field: [`PreventForgery`](login.md#forms-sent-by-other-sites) looks at where they come from.

To write an `@` followed by the name of a directive, double it: `@@if`.

`$view` is there in every template, for what has no directive: `$view->user()`, `$view->session()`, `$view->app()->name`, `$view->can('update', $book)`.

## While you work, and after

With `APP_DEBUG=true` a changed template is compiled again at the next request. In production run `php ardesia views:compile` during the release: it prepares every view, and stops if one has a mistake.
