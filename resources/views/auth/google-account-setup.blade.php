@extends('layouts.admin')

@section('title', 'Skapa konto')

@section('content')
    <section class="mx-auto mt-12 max-w-md space-y-6 rounded-xl border border-studio-line bg-studio-panel p-6 sm:p-8" aria-labelledby="setup-heading">
        <h1 id="setup-heading" class="text-2xl font-semibold tracking-tight">Skapa ett personalkonto?</h1>
        <p class="text-sm text-studio-muted">Det här Google-kontot är inte kopplat till något konto i Pressverket. Be en administratör koppla det till ditt befintliga konto, eller skapa ett nytt konto som väntar tills en administratör godkänner det.</p>
        <dl class="space-y-3 rounded-lg bg-studio-bg p-4 text-sm">
            <div>
                <dt class="font-medium text-studio-muted">Verifierad e-postadress</dt>
                <dd class="mt-1 break-all text-studio-ink">{{ $email }}</dd>
            </div>
            <div>
                <dt class="font-medium text-studio-muted">Google-ID</dt>
                <dd class="mt-1 break-all font-mono text-studio-ink">{{ $subject }}</dd>
            </div>
        </dl>
        <p class="text-xs text-studio-muted">Google-ID:t identifierar kontot och är inget lösenord. Dela det bara med administratören via en säker kanal.</p>
        <form method="POST" action="{{ route('auth.google.create-account') }}">
            @csrf
            <button type="submit" class="w-full rounded-lg bg-studio-brand px-4 py-3 text-sm font-semibold text-studio-on-brand hover:bg-studio-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Skapa konto som väntar på godkännande</button>
        </form>
        <a href="{{ route('login') }}" class="inline-flex text-sm font-medium text-studio-muted underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Avbryt</a>
    </section>
@endsection
