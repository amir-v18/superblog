@extends('layouts.admin')

{{-- One list page for both sidebar headings: "Publicerade" and "Under uppbyggnad" pass their own texts. --}}
@section('title', $pageTitle)
@section('main-class', 'w-full max-w-[1180px] px-[clamp(20px,4vw,56px)] py-10')

@section('content')
    <div>
        <p class="text-xs font-semibold uppercase tracking-widest text-studio-muted">{{ $pageTitle }}</p>
        <h1 class="mt-1 text-[34px] font-semibold tracking-tight">{{ $heading }}</h1>
        <p class="mt-2 text-studio-muted">{{ $intro }}</p>
    </div>

    @if ($superblogs->isEmpty())
        <p class="mt-8 rounded-xl border border-studio-line bg-studio-panel p-6 text-sm text-studio-muted">{{ $emptyText }}</p>
    @else
        <ul class="mt-8 grid grid-cols-[repeat(auto-fill,minmax(300px,1fr))] gap-4.5">
            @foreach ($superblogs as $superblog)
                <li><x-admin.superblog-card :superblog="$superblog" /></li>
            @endforeach
        </ul>
        @if ($superblogs->hasPages())
            <div class="mt-6">{{ $superblogs->links() }}</div>
        @endif
    @endif
@endsection
