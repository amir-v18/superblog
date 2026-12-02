@extends('layouts.admin')

@section('title', 'Rensa hämtade poster')

@section('content')
    <a href="{{ route('admin.superblogs.rss-sources.items.index', [$superblog, $rssSource]) }}" class="text-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Tillbaka till hämtade poster</a>
    <h1 class="mt-4 text-3xl font-semibold tracking-tight">Rensa alla hämtade poster?</h1>
    <p class="mt-2 text-studio-muted">{{ $rssSource->name }} · {{ $superblog->name }}</p>
    <div class="mt-6 rounded-xl border border-studio-bad/40 bg-studio-panel p-6">
        <p>Alla RSS-poster som sparats för flödet tas bort permanent. Artiklar som skapats från dem finns kvar, och flödet finns kvar.</p>
        <form method="POST" action="{{ route('admin.superblogs.rss-sources.items.clear.destroy', [$superblog, $rssSource]) }}" class="mt-6 flex items-center gap-4">
            @csrf
            @method('DELETE')
            <button type="submit" class="rounded-lg bg-studio-bad px-4 py-2 font-medium text-studio-on-bad hover:bg-studio-bad/85 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Ja, rensa posterna permanent</button>
            <a href="{{ route('admin.superblogs.rss-sources.items.index', [$superblog, $rssSource]) }}" class="text-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Avbryt</a>
        </form>
    </div>
@endsection
