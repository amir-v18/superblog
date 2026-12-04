@extends('layouts.admin')

@section('title', 'Ta bort kundlänkar')

@section('content')
    @php
        $primary = 'inline-flex h-10 items-center justify-center rounded-lg bg-studio-brand px-4 text-sm font-medium text-studio-on-brand hover:bg-studio-brand-hover studio-focus-ring';
        $danger = 'inline-flex h-10 items-center justify-center rounded-lg bg-studio-bad px-4 text-sm font-semibold text-studio-on-bad hover:bg-studio-bad/85 studio-focus-ring';
        $statusLabels = ['published' => 'Publicerad', 'draft' => 'Utkast'];
    @endphp

    <h1 class="text-3xl font-semibold tracking-tight">Ta bort kundlänkar</h1>
    <p class="mt-2 max-w-2xl text-studio-muted">
        När en kund slutar tas kundens länkar bort ur artiklarna, men artiklarna finns kvar. Länkar till exakt den domän du anger tas bort; www och underdomäner räknas som andra domäner.
        För produkt- och tjänstelänkar tas hela meningen med länken bort. Går det inte att ta bort meningen automatiskt blir artikeln ett utkast och en varning skapas.
    </p>

    <form method="GET" action="{{ route('admin.backlinks.index') }}" class="mt-8 flex flex-wrap items-end gap-3">
        <div class="flex flex-col gap-1.5">
            <label for="doman" class="text-sm font-medium">Kundens domän</label>
            <input id="doman" name="doman" type="text" value="{{ $input }}" placeholder="kund.se" autocomplete="off" required
                   @if ($invalid || $errors->has('doman')) aria-invalid="true" aria-describedby="doman-error" @endif
                   class="h-10 w-72 max-w-full rounded-lg border border-studio-line bg-studio-panel px-3 text-sm studio-focus-ring">
        </div>
        <button type="submit" class="{{ $primary }}">Sök länkar</button>
    </form>
    @if ($invalid || $errors->has('doman'))
        <p id="doman-error" role="alert" class="mt-2 text-sm text-studio-bad">{{ $errors->first('doman') ?: 'Ange en giltig domän, till exempel kund.se.' }}</p>
    @endif

    @if ($host)
        <section class="mt-8 rounded-xl border border-studio-line bg-studio-panel p-6" aria-labelledby="findings-heading">
            @if ($findings->isEmpty())
                <h2 id="findings-heading" class="text-lg font-semibold">Inga länkar till {{ $host }}</h2>
                <p class="mt-1 text-sm text-studio-muted">Inga artiklar i dina magasin länkar till exakt den domänen.</p>
            @else
                <h2 id="findings-heading" class="text-lg font-semibold">{{ $findings->count() === 1 ? '1 artikel länkar' : $findings->count().' artiklar länkar' }} till {{ $host }}</h2>
                <ul class="mt-4 divide-y divide-studio-line">
                    @foreach ($findings as $finding)
                        @php($article = $finding['article'])
                        <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-3">
                            <div class="min-w-0">
                                <a href="{{ route('admin.superblogs.articles.edit', [$article->superblog_id, $article]) }}" class="font-medium underline-offset-4 hover:underline studio-focus-ring">{{ $article->title }}</a>
                                <p class="text-sm text-studio-muted">
                                    {{ $article->superblog->name }} · {{ $statusLabels[$article->status] ?? $article->status }}
                                    @if ($finding['saved_links'] > 0) · {{ $finding['saved_links'] === 1 ? '1 sparad länk' : $finding['saved_links'].' sparade länkar' }} @endif
                                    @if ($finding['text_links'] > 0) · {{ $finding['text_links'] === 1 ? '1 länk i texten' : $finding['text_links'].' länkar i texten' }} @endif
                                    @if ($finding['saved_links'] === 0 && $finding['text_links'] === 0 && $finding['live']) · bara i den publicerade versionen @endif
                                </p>
                            </div>
                            @if ($finding['product_links'] > 0)
                                <span class="text-sm text-studio-pending">Meningen med produktlänken tas bort</span>
                            @endif
                        </li>
                    @endforeach
                </ul>

                <form method="POST" action="{{ route('admin.backlinks.destroy') }}" class="mt-6 flex flex-wrap items-center gap-3">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="doman" value="{{ $host }}">
                    <button type="submit" class="{{ $danger }}">Ta bort länkarna till {{ $host }}</button>
                    <p class="text-sm text-studio-muted">Ändringen syns direkt på publicerade artiklar och kan inte ångras.</p>
                </form>
            @endif
        </section>
    @endif
@endsection
