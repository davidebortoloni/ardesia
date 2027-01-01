<x-layout title="Sign up" narrow>
    <h1>Sign up</h1>
    <form method="post">
        <x-field name="name" label="Name" autocomplete="name" autofocus />
        <x-field name="email" label="Email" type="email" autocomplete="email" />
        <x-field name="password" label="Password" type="password" autocomplete="new-password" />
        <button>Create the account</button>
    </form>
    <p class="quiet">Already here? <a href="@route('login')">Log in</a></p>
</x-layout>
