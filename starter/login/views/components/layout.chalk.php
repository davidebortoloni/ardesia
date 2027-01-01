@props(string $title, bool $narrow = false)
<!doctype html>
<html lang="{{ $view->app()->locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ $view->app()->name }}</title>
    <link rel="icon" href="@asset('favicon.svg')" type="image/svg+xml">
    <link rel="stylesheet" href="@asset('app.css')">
    @stack('head')
</head>
<body>
    <header>
        <a href="@route('home')"><img src="@asset('favicon.svg')" alt=""> {{ $view->app()->name }}</a>
        @auth
        <a href="@route('account')">Account</a>
        <form method="post" action="@route('logout')"><button>Log out</button></form>
        @else
        <a href="@route('login')">Log in</a>
        <a href="@route('signup')">Sign up</a>
        @endauth
    </header>
    <main @class(['narrow' => $narrow])>
        {{ $slot }}
    </main>
</body>
</html>
