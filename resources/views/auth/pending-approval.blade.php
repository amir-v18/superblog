@extends('layouts.admin')

@section('title', 'Väntar på godkännande')

@section('content')
    <section class="mx-auto max-w-md rounded-xl border border-studio-line bg-studio-panel p-6 sm:p-8" aria-labelledby="approval-heading">
        <h1 id="approval-heading" class="text-2xl font-semibold tracking-tight">Kontot väntar på godkännande</h1>
        <p class="mt-4 text-studio-muted">Du är inloggad som <span class="break-all font-medium text-studio-ink">{{ auth()->user()->email }}</span>.</p>
        <p class="mt-4 text-studio-muted">En administratör behöver godkänna kontot innan du kan arbeta med magasinen. Titta in igen senare.</p>
        <form method="POST" action="{{ route('logout') }}" class="mt-6">
            @csrf
            <button type="submit" class="rounded-lg border border-studio-line px-4 py-2 text-sm font-semibold text-studio-ink hover:border-studio-brand studio-focus-ring">Logga ut eller byt konto</button>
        </form>
    </section>
@endsection
