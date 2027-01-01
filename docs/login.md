# Login and permissions

`php ardesia/bin/ardesia new blog --login` starts an application that already has the pages to sign up, log in, log out and choose a new password. This page explains what they use.

## The session

`StartSession` gives a request its session. In the starter application it is on every route of `routes/web.php`.

```php
<?php

use Ardesia\Http\Response;
use Ardesia\Session\Session;

final readonly class LanguageController
{
    public function store(string $language, Session $session): Response
    {
        $session->put('language', $language);
        $session->flash('message', 'Done.'); // for the next request only

        return Response::redirect('/');
    }
}
```

`SESSION_DRIVER` is `file` for one server and `database` for more than one. Every login starts a session with a new identifier. Scripts cannot read its cookie, and on a site with HTTPS the cookie never travels without it.

## Logging in

```php
<?php

use App\Models\User;
use App\Requests\Login;
use Ardesia\Auth\Auth;
use Ardesia\Auth\CurrentUser;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Ardesia\Validation\ValidationException;

final readonly class SessionController
{
    public function store(Login $data, Auth $auth, Request $request): Response
    {
        if (! $auth->attempt($data->email, $data->password, $request->ip, $data->remember)) {
            throw ValidationException::field('email', 'The address or the password is wrong.');
        }

        return Response::redirect('/account');
    }

    public function name(#[CurrentUser] User $user): string
    {
        return $user->name;
    }
}
```

After five wrong passwords in a minute for the same name, `attempt()` refuses the address they came from until the minute ends. With `remember: true` the login lasts for the days written in `config/auth.php`.

The `Authenticate` middleware lets through only who is logged in. A browser goes to the login page and then comes back, an API client gets a 401. `#[CurrentUser]` gives the user to a method.

Passwords are stored with bcrypt, by `Ardesia\Security\Hash`. Changing the password logs out every other device.

## Tokens for an API

```php
<?php

use App\Models\User;
use Ardesia\Auth\Tokens;
use Ardesia\Support\Clock;

function tokenFor(User $user, Tokens $tokens): string
{
    return $tokens->create($user, 'Phone of Ada', expires: Clock::in(90 * 86_400));
}
```

The text is shown once: the table keeps only its hash. The client sends it as `Authorization: Bearer …`, and `Authenticate` accepts it in the place of a session.

## Links that go by mail

`MailTokens` makes the token of a link that proves something, such as «I read the mail of this address»:

```php
<?php

use App\Models\User;
use Ardesia\Auth\MailTokens;

final readonly class AddressCheck
{
    public function __construct(private MailTokens $tokens)
    {
    }

    public function token(User $user): string
    {
        return $this->tokens->create($user, purpose: 'address', minutes: 60);
    }

    public function user(string $token): ?User
    {
        $user = $this->tokens->user($token, purpose: 'address');

        return $user instanceof User ? $user : null;
    }
}
```

Nothing is stored. A token stops working when its time is over, when it is used for another purpose, and as soon as the password or the username of the user changes.

## Permissions

A policy is a class with a method for each action, connected to the model by `#[Policy(BookPolicy::class)]`:

```php
<?php

use App\Models\Book;
use App\Models\User;

final readonly class BookPolicy
{
    public function create(User $user): bool
    {
        return $user->isEditor;
    }

    public function update(User $user, Book $book): bool
    {
        return $book->editorId === $user->id;
    }

    /** Null is a visitor who is not logged in. */
    public function view(?User $user, Book $book): bool
    {
        return $book->isPublic || $user !== null;
    }
}
```

```php
<?php

use App\Models\Book;
use Ardesia\Auth\Gate;

final readonly class EditorController
{
    public function update(Book $book, Gate $gate): Book
    {
        $gate->authorize('update', $book); // or a 403

        return $gate->allows('create', Book::class) ? $book : $book->refresh();
    }
}
```

In a view: `@can('update', $book) … @endcan`.

A policy that does not know an action is an error. It never answers yes by mistake.

## Forms sent by other sites

`PreventForgery` refuses a form that comes from another site. It reads the headers in which every current browser says where a request starts, so the forms need no secret field and a page can stay open for days. Sites that must send you forms, as a bank may, go in its list: `new Configured(PreventForgery::class, ['trusted' => ['https://pay.example.com']])`.

## Too many requests

`Throttle::perMinute(60)` and `Throttle::perHour(10)` on a route count the requests of each user, or of each address for who is not logged in. Over the limit the answer is a 429 that says how long to wait.
