@extends('layouts.admin')

@section('title', 'Kontot behöver kopplas')

@section('content')
    <section class="mx-auto mt-12 max-w-xl space-y-6 rounded-xl border border-studio-line bg-studio-panel p-6 sm:p-8" aria-labelledby="mapping-heading">
        <h1 id="mapping-heading" class="text-2xl font-semibold tracking-tight">Kontot behöver kopplas av en administratör</h1>
        <p class="text-sm text-studio-muted">Google-kontot är verifierat men kan inte användas ännu. Be en administratör att koppla det här Google-ID:t till rätt befintligt konto. Inga behörigheter har ändrats.</p>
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
        <p class="text-xs text-studio-muted">Google-ID:t identifierar kontot; det är inte ett lösenord eller en inloggningsnyckel. Dela det bara med Pressverkets administratör via en betrodd kanal.</p>
        <a href="{{ route('login') }}" class="inline-flex rounded-lg bg-studio-brand px-4 py-2 text-sm font-semibold text-studio-on-brand hover:bg-studio-brand-hover studio-focus-ring">Tillbaka till inloggningen</a>
    </section>
@endsection
