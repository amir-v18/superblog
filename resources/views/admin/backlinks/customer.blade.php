@extends('layouts.admin')

@section('title', ($host ?? 'Kund').' · Kundlänkar')

@section('content')
    @php
        $danger = 'inline-flex h-10 items-center justify-center rounded-lg bg-studio-bad px-4 text-sm font-semibold text-studio-on-bad hover:bg-studio-bad/85 studio-focus-ring';
        $secondary = 'inline-flex h-10 items-center justify-center rounded-lg border border-studio-line px-4 text-sm font-medium hover:border-studio-line-bright studio-focus-ring';
        $statusLabels = ['published' => 'Publicerad', 'draft' => 'Utkast'];
        $linkCount = (int) $magazines->sum('links');
        $articleCount = (int) $magazines->sum(fn (array $magazine): int => $magazine['articles']->count());
        // The removal also finds links that are only in the text or only live (BacklinkRemover::preview).
        $affected = $findings->count();
    @endphp

    <nav aria-label="Brödsmulor" class="text-sm text-studio-muted">
        <a href="{{ route('admin.backlinks.index') }}" class="hover:text-studio-ink hover:underline underline-offset-4 studio-focus-ring">← Alla kundlänkar</a>
    </nav>

    @if ($host === null)
        <h1 class="mt-4 text-3xl font-semibold tracking-tight">Ogiltig domän</h1>
        <p role="alert" class="mt-2 text-studio-bad">”{{ $input }}” är ingen giltig domän. Ange en giltig domän, till exempel kund.se.</p>
    @else
        <p class="mt-4 text-xs font-semibold tracking-[.12em] text-studio-muted uppercase">Kund</p>
        <h1 class="mt-1 text-3xl font-semibold tracking-tight break-all">{{ $host }}</h1>

        @if ($linkCount === 0 && $affected === 0)
            <p class="mt-6 rounded-xl border border-studio-line bg-studio-panel p-6 text-studio-muted">Inga länkar till {{ $host }} i dina magasin.</p>
        @else
            <dl class="mt-6 grid grid-cols-3 gap-3">
                @foreach ([['Länkar', $linkCount], ['Artiklar', $articleCount], ['Magasin', $magazines->count()]] as [$label, $value])
                    <div class="rounded-xl border border-studio-line bg-studio-panel px-5 py-4">
                        <dt class="text-[13px] text-studio-muted">{{ $label }}</dt>
                        <dd class="mt-1 text-2xl font-semibold tabular-nums">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>

            <div class="mt-6 flex flex-col gap-4">
                @foreach ($magazines as $magazine)
                    <section aria-labelledby="magazine-{{ $magazine['superblog']->getKey() }}" class="overflow-hidden rounded-xl border border-studio-line bg-studio-panel">
                        <header class="flex flex-wrap items-baseline justify-between gap-2 border-b border-studio-line px-5 py-3.5">
                            <h2 id="magazine-{{ $magazine['superblog']->getKey() }}" class="font-semibold">
                                {{ $magazine['superblog']->name }}
                                @if ($magazine['superblog']->domain)
                                    <span class="ml-1 text-sm font-normal text-studio-muted">{{ $magazine['superblog']->domain }}</span>
                                @endif
                            </h2>
                            <p class="text-sm text-studio-muted"><span class="font-semibold text-studio-ink tabular-nums">{{ $magazine['links'] }}</span> {{ $magazine['links'] === 1 ? 'gång' : 'gånger' }} i {{ $magazine['articles']->count() === 1 ? '1 artikel' : $magazine['articles']->count().' artiklar' }}</p>
                        </header>
                        <ul class="divide-y divide-studio-line">
                            @foreach ($magazine['articles'] as $article)
                                <li class="px-5 py-3.5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('admin.superblogs.articles.edit', [$magazine['superblog'], $article['id']]) }}" class="font-medium underline decoration-studio-line underline-offset-4 hover:decoration-current studio-focus-ring">{{ $article['title'] }}</a>
                                        <span @class(['rounded-full px-2 py-px text-xs font-medium', 'bg-studio-live text-studio-ok' => $article['status'] === 'published', 'bg-studio-pill text-studio-muted' => $article['status'] !== 'published'])>{{ $statusLabels[$article['status']] ?? $article['status'] }}</span>
                                    </div>
                                    <ul class="mt-1.5 space-y-1 text-sm">
                                        @foreach ($article['links'] as $link)
                                            <li class="flex flex-wrap items-baseline gap-x-2 text-studio-muted">
                                                <span class="shrink-0 rounded border border-studio-line px-1.5 text-[11px] font-medium">{{ $link['in_text'] ? 'I texten' : 'Källor' }}</span>
                                                <span class="text-studio-ink">”{{ $link['anchor_text'] }}”</span>
                                                <span class="break-all">→ {{ $link['url'] }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>

            {{-- Removal sits at the end, apart from the overview, and needs a confirmation. Without JS the button opens
                 nothing, so the dialog's own form is the only way to remove. --}}
            <section aria-labelledby="remove-heading" class="mt-8 rounded-xl border border-studio-bad/40 bg-studio-panel p-5">
                <h2 id="remove-heading" class="font-semibold">Har kunden slutat?</h2>
                <p class="mt-1 text-sm text-studio-muted">
                    Tar bort alla länkar till {{ $host }} i {{ $affected === 1 ? '1 artikel' : $affected.' artiklar' }}, även i publicerade versioner.
                    Bara länken försvinner: texten finns kvar och artiklarna behåller sin status.
                </p>
                <button type="button" data-open-dialog="remove-customer-links" class="{{ $danger }} mt-4">Ta bort kundens länkar</button>
            </section>

            <dialog id="remove-customer-links" aria-labelledby="remove-dialog-heading" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-xl border border-studio-bad/40 bg-studio-panel p-0 text-studio-ink shadow-xl backdrop:bg-black/60">
                <div class="p-5">
                    <h2 id="remove-dialog-heading" class="text-lg font-semibold">Ta bort alla länkar till {{ $host }}?</h2>
                    <p class="mt-2 text-sm text-studio-muted">Länkarna försvinner direkt ur {{ $affected === 1 ? '1 artikel' : $affected.' artiklar' }} och kan inte återställas. Texten finns kvar.</p>
                    <form method="POST" action="{{ route('admin.backlinks.destroy') }}" class="mt-5 flex flex-wrap justify-end gap-3">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="doman" value="{{ $host }}">
                        <button type="button" data-close-dialog class="{{ $secondary }}">Avbryt</button>
                        <button type="submit" class="{{ $danger }}">Ta bort länkarna</button>
                    </form>
                </div>
            </dialog>
        @endif
    @endif
@endsection
