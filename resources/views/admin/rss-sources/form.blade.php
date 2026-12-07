@extends('layouts.admin')

@section('title', $rssSource->exists ? 'Redigera flöde' : 'Lägg till flöde')

@section('content')
    <a href="{{ route('admin.superblogs.rss-sources.index', $superblog) }}" class="text-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Tillbaka till flödena</a>
    <h1 class="mt-4 text-3xl font-semibold tracking-tight">{{ $rssSource->exists ? 'Redigera flöde' : 'Lägg till flöde' }}</h1>
    <p class="mt-2 text-studio-muted">{{ $superblog->name }}</p>

    @if ($errors->any())
        <div role="alert" class="mt-6 rounded-lg border border-studio-bad/40 bg-studio-bad-bg p-4 text-studio-bad">
            <p class="font-medium">Rätta följande:</p>
            <ul class="mt-2 list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $rssSource->exists ? route('admin.superblogs.rss-sources.update', [$superblog, $rssSource]) : route('admin.superblogs.rss-sources.store', $superblog) }}" class="mt-6 space-y-5 rounded-xl border border-studio-line bg-studio-panel p-6">
        @csrf
        @if ($rssSource->exists)
            @method('PUT')
        @endif
        @if (request('fran') === 'byggaren' || old('fran') === 'byggaren')
            <input type="hidden" name="fran" value="byggaren">
        @endif
        <div>
            <label for="name" class="block text-sm font-medium">Flödets namn</label>
            <input id="name" name="name" value="{{ old('name', $rssSource->name) }}" required maxlength="255" class="mt-2 w-full rounded-lg border border-studio-line bg-studio-bg p-3 focus-visible:outline-2 focus-visible:outline-studio-brand studio-light:border-studio-field-line">
        </div>
        <div>
            <label for="url" class="block text-sm font-medium">Flödets adress</label>
            <input id="url" name="url" type="url" value="{{ old('url', $rssSource->url) }}" required maxlength="65535" placeholder="https://exempel.se/rss.xml" class="mt-2 w-full rounded-lg border border-studio-line bg-studio-bg p-3 focus-visible:outline-2 focus-visible:outline-studio-brand studio-light:border-studio-field-line">
        </div>
        <div>
            <label for="daily_limit" class="block text-sm font-medium">Dagsgräns för automatisk hämtning</label>
            <input id="daily_limit" name="daily_limit" type="number" inputmode="numeric" min="1" max="500" step="1" value="{{ old('daily_limit', $rssSource->daily_limit) }}" required aria-describedby="daily-limit-help" class="mt-2 w-28 rounded-lg border border-studio-line bg-studio-bg p-3 focus-visible:outline-2 focus-visible:outline-studio-brand studio-light:border-studio-field-line">
            <p id="daily-limit-help" class="mt-1 text-sm text-studio-muted">Max nya artiklar per dygn. Resten hoppas över.</p>
        </div>
        <div>
            <input type="hidden" name="is_active" value="0">
            <label class="flex items-center gap-3 text-sm font-medium">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $rssSource->exists ? $rssSource->is_active : true)) class="rounded border-studio-line">
                Aktivt
            </label>
        </div>
        <div class="flex items-center gap-4">
            <button type="submit" class="rounded-lg bg-studio-brand px-4 py-2 font-medium text-studio-on-brand hover:bg-studio-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Spara flöde</button>
            <a href="{{ route('admin.superblogs.rss-sources.index', $superblog) }}" class="text-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Avbryt</a>
        </div>
    </form>
@endsection
