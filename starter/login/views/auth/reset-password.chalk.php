@props(string $token)

<x-layout title="Choose a new password" narrow>
    <h1>Choose a new password</h1>
    <form method="post" action="@route('password.choose', token: $token)">
        <x-field name="password" label="New password" type="password" autocomplete="new-password" autofocus />
        <button>Save and log in</button>
    </form>
</x-layout>
