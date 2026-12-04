@extends('layouts.admin')

@section('title', 'Varningar')

@section('content')
    @php
        $isAdmin = auth()->user()->is_super_admin === true;
        $secondary = 'inline-flex h-9 items-center justify-center rounded-lg border border-studio-line px-3 text-sm font-medium hover:border-studio-line-bright studio-focus-ring';
        $primary = 'inline-flex h-9 items-center justify-center rounded-lg bg-studio-brand px-3 text-sm font-medium text-studio-on-brand hover:bg-studio-brand-hover studio-focus-ring';
    @endphp

    <h1 class="text-3xl font-semibold tracking-tight">Varningar</h1>
    <p class="mt-2 text-studio-muted">
        @if ($isAdmin)
            Problem i alla magasin. Varningar försvinner av sig själva när problemet är löst, eller när du markerar dem som åtgärdade.
        @else
            Problem i dina magasin. Varningar försvinner av sig själva när problemet är löst. Behöver en admin hjälpa till? Använd Meddela admin.
        @endif
    </p>

    @if ($warnings->isEmpty())
        <p class="mt-8 rounded-xl border border-studio-line bg-studio-panel p-6 text-studio-muted">Inga öppna varningar just nu.</p>
    @else
        <ul class="mt-8 flex flex-col gap-3" aria-label="Öppna varningar">
            @foreach ($warnings as $warning)
                @php($url = $warning->targetUrl(auth()->user()))
                <li class="rounded-xl border bg-studio-panel p-5 {{ $warning->isError() ? 'border-studio-bad/40' : 'border-studio-warn-line' }} {{ $isAdmin && $warning->reported_at ? 'ring-2 ring-studio-brand/50' : '' }}">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="rounded-full px-2 py-px text-xs font-bold text-studio-on-bad {{ $warning->isError() ? 'bg-studio-bad' : 'bg-studio-pending' }}">{{ $warning->isError() ? 'Fel' : 'Varning' }}</span>
                        <span class="font-medium">{{ $warning->superblog?->name ?? 'Alla magasin' }}</span>
                        <span class="text-studio-muted">·</span>
                        <time datetime="{{ $warning->last_occurred_at->toIso8601String() }}" class="text-studio-muted">{{ $warning->last_occurred_at->locale('sv')->diffForHumans() }}</time>
                        @if ($warning->occurrences > 1)
                            <span class="text-studio-muted">· {{ $warning->occurrences }} gånger</span>
                        @endif
                    </div>

                    <h2 class="mt-2 font-semibold">{{ $warning->title() }}</h2>
                    @if ($warning->article)
                        <p class="mt-0.5 text-sm">{{ $warning->article->title }}</p>
                    @elseif ($warning->rssSource)
                        <p class="mt-0.5 break-all text-sm">{{ $warning->rssSource->url }}</p>
                    @endif
                    <p class="mt-1 text-sm text-studio-muted">{{ $warning->message }}</p>

                    @if ($warning->reported_at)
                        <p class="mt-2 text-sm font-medium text-studio-pending">
                            Meddelad till admin{{ $warning->reporter ? ' av '.$warning->reporter->name : '' }} {{ $warning->reported_at->locale('sv')->diffForHumans() }}
                        </p>
                    @endif

                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        @if ($url)
                            <a href="{{ $url }}" class="{{ $primary }}">{{ $warning->targetLabel() }}</a>
                        @endif
                        @can('resolve', $warning)
                            <form method="POST" action="{{ route('admin.warnings.resolve', $warning) }}">
                                @csrf
                                <button type="submit" class="{{ $secondary }}">Åtgärdad</button>
                            </form>
                        @elsecan('report', $warning)
                            @if (! $warning->reported_at)
                                <form method="POST" action="{{ route('admin.warnings.report', $warning) }}">
                                    @csrf
                                    <button type="submit" class="{{ $secondary }}">Meddela admin</button>
                                </form>
                            @endif
                        @endcan
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
