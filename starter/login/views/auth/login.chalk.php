<x-layout title="Log in" narrow>
    <h1>Log in</h1>
    <form method="post">
        <x-field name="email" label="Email" type="email" autocomplete="username" autofocus />
        <x-field name="password" label="Password" type="password" autocomplete="current-password" />
        <label class="check"><input type="checkbox" name="remember" value="1" @checked($view->old('remember') === '1')> Remember me on this computer</label>
        <button>Log in</button>
    </form>
    <p class="quiet"><a href="@route('password.ask')">Forgot the password?</a></p>
</x-layout>
