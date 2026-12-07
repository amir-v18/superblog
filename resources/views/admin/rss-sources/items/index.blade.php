@extends('layouts.admin')

@section('title', 'Hämtade poster · '.$rssSource->name)

@section('content')
    <a href="{{ route('admin.superblogs.rss-sources.index', $superblog) }}" class="text-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Tillbaka till flödena</a>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-3xl font-semibold tracking-tight">Hämtade poster</h1>
            <p class="mt-2 text-studio-muted">{{ $rssSource->name }} · {{ $superblog->name }}</p>
        </div>
        @can('update', $superblog)
            <div class="flex flex-wrap items-center gap-4">
                <form method="POST" action="{{ route('admin.superblogs.rss-sources.fetch', [$superblog, $rssSource]) }}">
                    @csrf
                    <button type="submit" class="rounded-lg bg-studio-brand px-4 py-2 text-sm font-medium text-studio-on-brand hover:bg-studio-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">↻ Hämta nu</button>
                </form>
                <a href="{{ route('admin.superblogs.rss-sources.items.clear', [$superblog, $rssSource]) }}" class="text-sm text-studio-bad underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Rensa alla poster</a>
            </div>
        @endcan
    </div>

    <section class="mt-8 rounded-xl border border-studio-line bg-studio-panel p-6" aria-label="Hämtade RSS-poster">
        @forelse ($rssItems as $rssItem)
            <article class="border-b border-studio-line py-5 last:border-b-0">
                <h2 class="text-lg font-semibold">{{ $rssItem->title }}</h2>
                <p class="mt-1 text-sm text-studio-muted">
                    @if ($rssItem->published_at)
                        Publicerad {{ $rssItem->published_at->locale('sv')->translatedFormat('j M Y H:i') }}
                    @else
                        Publiceringsdatum saknas
                    @endif
                </p>
                @if ($rssItem->url !== '')
                    @if (in_array(strtolower((string) parse_url($rssItem->url, PHP_URL_SCHEME)), ['http', 'https'], true))
                        <p class="mt-2 break-all text-sm"><a href="{{ $rssItem->url }}" target="_blank" rel="noopener noreferrer" class="underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">{{ $rssItem->url }}</a></p>
                    @else
                        <p class="mt-2 break-all text-sm text-studio-muted">{{ $rssItem->url }}</p>
                    @endif
                @endif
                @if ($rssItem->summary || $rssItem->content)
                    <p class="mt-3 whitespace-pre-line text-sm text-studio-muted">{{ \Illuminate\Support\Str::limit(strip_tags($rssItem->summary ?: $rssItem->content), 500) }}</p>
                @endif
                @can('manageArticles', $superblog)
                    <div class="mt-4 flex flex-wrap items-center gap-4">
                        @if ($rssItem->article)
                            <a href="{{ route('admin.superblogs.articles.edit', [$superblog, $rssItem->article]) }}" class="text-sm font-medium underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Redigera artikel</a>
                            <x-admin.status-pill :live="$rssItem->article->status === 'published'" />
                        @else
                            @if ($rssItem->skipped_at)
                                <span class="rounded-full border border-studio-line px-2.5 py-0.5 text-[13px] text-studio-muted">Överhoppad (dagsgräns)</span>
                            @endif
                            {{-- Fetching creates the article automatically; this shows when it was deleted, the item was skipped over the daily cap, or it is older than that. --}}
                            <form method="POST" action="{{ route('admin.superblogs.rss-sources.items.article.store', [$superblog, $rssSource, $rssItem]) }}">
                                @csrf
                                <button type="submit" class="rounded-lg bg-studio-brand px-3 py-2 text-sm font-medium text-studio-on-brand hover:bg-studio-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Skapa artikel</button>
                            </form>
                        @endif
                    </div>
                @endcan
                @can('update', $superblog)
                    <a href="{{ route('admin.superblogs.rss-sources.items.delete', [$superblog, $rssSource, $rssItem]) }}" class="mt-4 inline-block text-sm text-studio-bad underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Ta bort post</a>
                @endcan
            </article>
        @empty
            <p class="py-4 text-sm text-studio-muted">Inga poster ännu.</p>
        @endforelse
        <div class="mt-4">{{ $rssItems->links() }}</div>
    </section>
@endsection
