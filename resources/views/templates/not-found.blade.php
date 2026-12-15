@use('App\Support\ArticleSearch')
{{-- A published magazine's 404 (App\Support\MagazineNotFoundPage), inside the template's own article layout. --}}
@extends($layout)

@section('title', 'Sidan finns inte – '.$siteName)
{{-- A missing page has no canonical address of its own. --}}
@section('no-canonical', '1')

@push('head')
    <meta name="robots" content="noindex, follow">
@endpush

@section('content')
    <div class="mx-auto w-full max-w-[720px] py-8 font-body text-ink">
        <p class="text-sm font-semibold tracking-[.12em] text-muted uppercase">Fel 404</p>
        <h1 class="mt-2 font-display text-[clamp(32px,5vw,48px)] leading-[1.1] font-semibold tracking-[-.02em] text-balance">Sidan finns inte</h1>
        <p class="mt-4 text-[18px] leading-[1.6]">Adressen kan vara felstavad, eller så har sidan flyttats eller tagits bort. Prova att söka, eller gå till förstasidan.</p>

        <form method="GET" action="{{ $searchUrl }}" role="search" class="mt-8 flex gap-2 max-[420px]:flex-col">
            <label for="not-found-search" class="sr-only">Sök bland artiklarna</label>
            <input id="not-found-search" type="search" name="q" maxlength="{{ ArticleSearch::MAX_LENGTH }}" placeholder="Vad letar du efter?"
                   class="min-h-11 min-w-0 flex-1 rounded-[3px] border border-ink/30 bg-paper px-3 text-[17px] text-ink placeholder:text-ink/50 focus-visible:border-primary focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary">
            <button type="submit" class="min-h-11 rounded-[3px] bg-primary px-5 text-[15px] font-semibold text-paper hover:bg-deep focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">Sök</button>
        </form>

        <p class="mt-8">
            <a href="{{ $homeUrl }}" class="inline-flex min-h-11 items-center rounded-[3px] border border-ink/30 px-5 text-[15px] font-semibold hover:border-primary hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">← Till förstasidan</a>
        </p>
    </div>
@endsection
