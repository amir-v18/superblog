@extends('layouts.admin')

@section('title', 'Åtkomsten är borttagen')

@section('content')
    <section class="mx-auto max-w-md rounded-xl border border-studio-line bg-studio-panel p-6 sm:p-8" aria-labelledby="access-revoked-heading">
        <h1 id="access-revoked-heading" class="text-2xl font-semibold tracking-tight">Din åtkomst har tagits bort</h1>
        <p class="mt-4 text-studio-muted">Du är inloggad som <span class="break-all font-medium text-studio-ink">{{ auth()->user()->email }}</span>.</p>
        <p class="mt-4 text-studio-muted">Kontot har inte längre tillgång till Pressverket. Kontakta en administratör om du tror att det är fel.</p>
        <form method="POST" action="{{ route('logout') }}" class="mt-6">
            @csrf
            <button type="submit" class="rounded-lg border border-studio-line px-4 py-2 text-sm font-semibold text-studio-ink hover:border-studio-brand studio-focus-ring">Logga ut eller byt konto</button>
        </form>
    </section>
@endsection
