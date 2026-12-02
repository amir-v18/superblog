@extends('layouts.admin')

@section('title', 'Översikt')

{{-- Left-aligned, unlike the layout's centered default. --}}
@section('main-class', 'w-full max-w-[1180px] px-[clamp(20px,4vw,56px)] py-10')

@section('content')
    @php
        $gridClasses = 'mt-4 grid grid-cols-[repeat(auto-fill,minmax(300px,1fr))] gap-4.5';
    @endphp

    @if ($isAdmin)
    {{-- Personal and Mallar live in the sidebar's Administration group. --}}
    <div>
        <p class="text-xs font-semibold uppercase tracking-widest text-studio-muted">Översikt</p>
        <h1 class="mt-1 text-[34px] font-semibold tracking-tight">Dina magasin</h1>
        <p class="mt-2 text-studio-muted">Här ser du magasinen du har tillgång till, både de som är publicerade och de som byggs.</p>
    </div>

    <section class="mt-10" aria-labelledby="published-heading">
        <h2 id="published-heading" class="text-lg font-semibold">
            Publicerade sajter <span class="font-normal text-studio-muted">({{ $published->total() }})</span>
        </h2>
        @if ($published->isEmpty())
            <p class="mt-4 text-sm text-studio-muted">Inga publicerade sajter ännu. Publicera ett utkast så hamnar det här.</p>
        @else
            <ul class="{{ $gridClasses }}">
                @foreach ($published as $superblog)
                    <li><x-admin.superblog-card :superblog="$superblog" /></li>
                @endforeach
            </ul>
        @endif
        @if ($published->hasPages())
            <div class="mt-6">{{ $published->links() }}</div>
        @endif
    </section>

    <section class="mt-12" aria-labelledby="drafts-heading">
        <h2 id="drafts-heading" class="text-lg font-semibold">
            Under uppbyggnad <span class="font-normal text-studio-muted">({{ $drafts->total() }})</span>
        </h2>
        @if ($drafts->isEmpty())
            <p class="mt-4 text-sm text-studio-muted">Inga magasin under uppbyggnad. Starta ett med “+ Nytt magasin” i menyn till vänster.</p>
        @else
            <ul class="{{ $gridClasses }}">
                @foreach ($drafts as $superblog)
                    <li><x-admin.superblog-card :superblog="$superblog" /></li>
                @endforeach
            </ul>
        @endif
        @if ($drafts->hasPages())
            <div class="mt-6">{{ $drafts->links() }}</div>
        @endif
    </section>
    @else
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-studio-muted">Översikt</p>
            <h1 class="mt-1 text-[34px] font-semibold tracking-tight">Dina Superblogs</h1>
            <p class="mt-2 text-studio-muted">Här ser du alla Superblogs som du är tilldelad, oavsett om de är publicerade eller under uppbyggnad.</p>
        </div>

        <section class="mt-10" aria-labelledby="assigned-superblogs-heading">
            <h2 id="assigned-superblogs-heading" class="text-lg font-semibold">Tilldelade Superblogs <span class="font-normal text-studio-muted">({{ $superblogs->total() }})</span></h2>
            @if ($superblogs->isEmpty())
                <p class="mt-4 text-sm text-studio-muted">Du har inga tilldelade Superblogs ännu.</p>
            @else
                <ul class="{{ $gridClasses }}">
                    @foreach ($superblogs as $superblog)
                        <li><x-admin.superblog-card :superblog="$superblog" /></li>
                    @endforeach
                </ul>
            @endif
            @if ($superblogs->hasPages())
                <div class="mt-6">{{ $superblogs->links() }}</div>
            @endif
        </section>
    @endif
@endsection
