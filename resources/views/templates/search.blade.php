@use('App\Support\ArticleSearch')
@use('Illuminate\Support\Str')
{{-- Reader search (App\Support\ArticleSearch), inside the template's own article layout like the fixed pages.
     A plain GET form, so it works without JavaScript; results are never indexed, but their links are followed. --}}
@extends($layout)

@section('title', ($query !== '' ? 'Sök: '.$query : 'Sök').' – '.$siteName)
@section('meta_description', 'Sök bland artiklarna i '.$siteName.'.')

{{-- The preview's layout already says noindex, nofollow. --}}
@unless ($isPreview)
    @push('head')
        <meta name="robots" content="noindex, follow">
    @endpush
@endunless

@section('content')
    <div class="mx-auto w-full max-w-[720px] py-4 font-body text-ink">
        <p class="mb-6 text-sm">
            <a href="{{ $homeUrl }}" class="text-muted hover:text-primary hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">← Förstasidan</a>
        </p>

        <h1 class="font-display text-[clamp(32px,5vw,48px)] leading-[1.1] font-semibold tracking-[-.02em]">Sök</h1>

        <form method="GET" action="{{ $searchUrl }}" role="search" class="mt-6 flex gap-2 max-[420px]:flex-col">
            <label for="search-query" class="sr-only">Sök bland artiklarna</label>
            <input id="search-query" type="search" name="q" value="{{ $query }}" maxlength="{{ ArticleSearch::MAX_LENGTH }}"
                   placeholder="Vad letar du efter?" @if ($query === '') autofocus @endif
                   class="min-h-11 min-w-0 flex-1 rounded-[3px] border border-ink/30 bg-paper px-3 text-[17px] text-ink placeholder:text-ink/50 focus-visible:border-primary focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary">
            <button type="submit" class="min-h-11 rounded-[3px] bg-primary px-5 text-[15px] font-semibold text-paper hover:bg-deep focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">Sök</button>
        </form>

        @if ($results === null)
            @if ($query !== '')
                <p class="mt-8 text-muted">Skriv minst {{ ArticleSearch::MIN_LENGTH }} tecken för att söka.</p>
            @endif
        @elseif ($results->total() === 0)
            <p class="mt-8" role="status">Inga artiklar hittades för <strong class="wrap-anywhere">”{{ $query }}”</strong>. Prova andra eller färre ord.</p>
        @else
            <p class="mt-8 text-sm text-muted" role="status">
                {{ $results->total() }} {{ $results->total() === 1 ? 'träff' : 'träffar' }} för <strong class="text-ink wrap-anywhere">”{{ $query }}”</strong>
            </p>

            <ol class="mt-4 divide-y divide-line border-y border-line">
                @foreach ($results as $article)
                    <li class="py-5">
                        <h2 class="font-display text-[22px] leading-tight font-semibold wrap-anywhere">
                            <a href="{{ $articleUrls[$article->getKey()] }}" class="hover:text-primary hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">{{ $article->title }}</a>
                        </h2>
                        @if ($article->published_at)
                            <p class="mt-1 text-sm text-muted"><time datetime="{{ $article->published_at->toIso8601String() }}">{{ $article->published_at->locale('sv')->isoFormat('D MMMM YYYY') }}</time></p>
                        @endif
                        @if ($introductions[$article->getKey()] ?? '')
                            <p class="mt-2 text-[16px] leading-[1.6] wrap-anywhere">{{ Str::limit($introductions[$article->getKey()], 220) }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>

            <div class="mt-8">
                @include('templates.partials.pagination', ['paginator' => $results])
            </div>
        @endif
    </div>
@endsection
