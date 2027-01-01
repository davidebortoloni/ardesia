@use(App\Models\User)
@props(User $user)

<x-layout title="Account">
    <h1>Hi {{ $user->name }}</h1>
    <p class="quiet">You are logged in as {{ $user->email }}. This page is <code>views/account.chalk.php</code>.</p>
</x-layout>
