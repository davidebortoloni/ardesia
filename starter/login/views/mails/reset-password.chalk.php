@props(string $name, string $token)

<x-mail title="Choose a new password">
    <p>Hi {{ $name }},</p>
    <p>somebody asked for a new password for your account on {{ $view->app()->name }}. If it was you, choose it here:</p>
    <x-mail.button href="@route('password.choose', token: $token)">Choose a new password</x-mail.button>
    <p>The link is good for one hour. If it was not you, there is nothing to do: the password stays the same.</p>
</x-mail>
