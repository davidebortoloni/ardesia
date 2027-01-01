# Validation

What a request must contain is a class. Its constructor says everything: the types, what can be missing, and the rules as attributes.

```php
<?php

namespace App\Requests;

use Ardesia\Http\UploadedFile;
use Ardesia\Validation\After;
use Ardesia\Validation\Data;
use Ardesia\Validation\Email;
use Ardesia\Validation\File;
use Ardesia\Validation\Length;
use Ardesia\Validation\ListOf;
use Ardesia\Validation\Range;
use DateTimeImmutable;

enum Delivery: string
{
    case Home = 'home';
    case Shop = 'shop';
}

final readonly class OrderLine extends Data
{
    public function __construct(
        public int $bookId,
        #[Range(min: 1, max: 20)]
        public int $copies = 1,
    ) {
    }
}

final readonly class NewOrder extends Data
{
    /** @param list<OrderLine> $lines */
    public function __construct(
        #[Email]
        public string $email,
        public Delivery $delivery,
        #[ListOf(OrderLine::class)]
        public array $lines,
        #[After('today')]
        public ?DateTimeImmutable $notBefore = null,
        #[Length(max: 500)]
        public string $note = '',
        #[File(maxKilobytes: 2048, types: ['application/pdf'])]
        public ?UploadedFile $purchaseOrder = null,
    ) {
    }
}
```

Ask for it in a controller:

```php
<?php

use App\Requests\NewOrder;

final readonly class OrderController
{
    /** @return array<string, int|string> */
    public function store(NewOrder $order): array
    {
        return ['lines' => count($order->lines), 'delivery' => $order->delivery->value];
    }
}
```

When something is wrong the controller never runs. A JSON client gets a 422 with the errors of each field, in `lines.0.copies` form for the nested ones. A browser goes back to the page of the form, which finds the messages with `@error` and what had been written with `@old`.

## What can be missing

- A nullable property becomes `null`.
- A property with a default takes the default.
- A `bool` becomes `false`, because a browser does not send the boxes that are not ticked.
- Everything else is required.

Names follow PHP in the class and `snake_case` in the request: `$notBefore` reads `not_before`. Texts are trimmed, and an empty text counts as missing.

## The rules

| Attribute | Checks |
| --- | --- |
| `Length(min, max)` | The characters of a text |
| `Range(min, max)` | A number |
| `Count(min, max)` | The items of a list |
| `Email`, `Url`, `Uuid` | The format |
| `Pattern('/^[A-Z]{3}$/')` | A regular expression |
| `OneOf('a', 'b')` | A few fixed values. An enum says the same with a type. |
| `After('now')`, `Before('+1 year')` | A date |
| `Same('field')` | The same value as another field |
| `Distinct` | A list without repetitions |
| `Exists('books')`, `Unique('users', 'email')` | The database |
| `File(maxKilobytes, types)` | An uploaded file. The type is read from the content. |
| `Password(min)` | A password: long enough, and not one of the most common |

`Unique` can skip the row that is being changed: `#[Unique('users', 'email', except: 'user')]` ignores the one in the route parameter `{user}`.

## A rule of yours

```php
<?php

use Ardesia\Validation\Context;
use Ardesia\Validation\Failure;
use Ardesia\Validation\Rule;

#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class EvenNumber implements Rule
{
    public function check(mixed $value, Context $context): ?Failure
    {
        return is_int($value) && $value % 2 === 0 ? null : new Failure('The :field must be even.');
    }
}
```

`$context` gives the other fields of the input and the container, for a rule that needs a service.

Some checks happen in the middle of the work, as a wrong password does. Throw the same error from there:

```php
<?php

use Ardesia\Validation\ValidationException;

throw ValidationException::field('email', 'This address is not in our list.');
```

## Other languages

Write `lang/it.php` and set `APP_LOCALE=it`:

```php
<?php

return [
    'validation' => [
        'required' => 'Il campo :field è obbligatorio.',
        'email' => 'Il campo :field deve essere un indirizzo email.',
    ],
    'fields' => [
        'not_before' => 'data di consegna',
    ],
];
```

The messages that are not in the file stay in English. Their names are in [`src/Validation/Messages.php`](https://github.com/davidebortoloni/ardesia/blob/main/src/Validation/Messages.php).
