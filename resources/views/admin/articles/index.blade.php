@extends('layouts.admin')

@section('title', isset($superblog) ? $superblog->name.' · Artiklar' : 'Artiklar')

@section('content')
    @isset($superblog)
        @include('admin.superblogs._section-tabs', ['activeTab' => 'articles'])
    @endisset

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-semibold tracking-tight">{{ isset($superblog) ? $superblog->name.' · Artiklar' : 'Artiklar' }}</h1>
            <p class="mt-2 text-studio-muted">{{ isset($superblog) ? 'Alla artiklar i magasinet.' : 'Artiklar från magasinen du har tillgång till.' }}</p>
        </div>
    </div>

    <section class="mt-8 overflow-hidden rounded-xl border border-studio-line bg-studio-panel" aria-label="Artiklar">
        @if ($articles->isEmpty())
            <p class="p-6 text-sm text-studio-muted">Inga artiklar än. Hämta ett RSS-flöde eller skriv en artikel i Innehåll.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-170 text-left text-sm">
                    <thead class="border-b border-studio-line text-xs uppercase tracking-wide text-studio-muted">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Rubrik</th>
                            <th scope="col" class="px-5 py-3 font-medium">Magasin</th>
                            <th scope="col" class="px-5 py-3 font-medium">Status</th>
                            <th scope="col" class="px-5 py-3 font-medium">Källa</th>
                            <th scope="col" class="px-5 py-3 font-medium">Senast ändrad</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-studio-line">
                        @foreach ($articles as $article)
                            <tr>
                                <td class="px-5 py-4 font-medium">
                                    <a href="{{ route('admin.superblogs.articles.edit', [$article->superblog, $article]) }}" class="underline decoration-studio-line underline-offset-4 hover:decoration-current focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">
                                        {{ $article->title }}
                                    </a>
                                </td>
                                <td class="px-5 py-4 text-studio-muted">{{ $article->superblog->name }}</td>
                                <td class="px-5 py-4">{{ $article->status === 'published' ? 'Publicerad' : 'Utkast' }}</td>
                                <td class="px-5 py-4">{{ $article->source_type === 'rss' ? 'RSS' : 'Manuell' }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-studio-muted">{{ $article->updated_at?->locale('sv')->translatedFormat('j M Y H:i') ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-studio-line px-5 py-4">{{ $articles->links() }}</div>
        @endif
    </section>
@endsection
