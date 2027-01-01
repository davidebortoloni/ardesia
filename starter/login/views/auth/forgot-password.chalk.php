@props(bool $isSent)

<x-layout title="Forgot the password" narrow>
    <h1>Forgot the password?</h1>
    @if ($isSent)
    <p class="message" role="status">If there is an account with that address, a link is on its way. It is good for one hour.</p>
    @else
    <p class="quiet">Write the address of your account: a link to choose a new one will arrive there.</p>
    @endif
    <form method="post">
        <x-field name="email" label="Email" type="email" autocomplete="username" />
        <button>Send the link</button>
    </form>
</x-layout>
