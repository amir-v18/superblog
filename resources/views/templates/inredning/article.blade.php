@extends('templates.inredning.layout')

@section('title', $article['meta_title'] ?? $article['title'])
{{-- Social cards cut titles after about 70 characters, as on the other article pages. --}}
@section('social_title', \Illuminate\Support\Str::limit($article['meta_title'] ?? $article['title'], 70, '…', preserveWords: true))
{{-- A null value here would open a long section that is never closed, so it must always be a string. --}}
@section('meta_description', $article['description'] ?? '')
@section('og_type', 'article')

@section('content')
    @include('templates.partials.article-meta')

    @php
        $image = $article['image'] ?? null;
        $hasImage = is_array($image) && ! empty($image['src']);
        // The byline comes from the article page data as it is; this template never adds a name of its own.
        $author = $article['author'] ?? null;
        $contentModifiedAt = $article['content_modified_at'] ?? null;
        $hasContentModification = $contentModifiedAt && $contentModifiedAt->greaterThan($article['created_at']);
        // RSS articles always go through AI transformation (RSS → AI → Article); there is no "ai" source type.
        $isAiProcessed = $article['is_ai_processed'] ?? $article['source_type'] === 'rss';
        $smallCaps = 'text-[11px] tracking-[.14em] uppercase';
    @endphp

    <article class="mx-auto max-w-[1100px]">
        <p class="mb-10 {{ $smallCaps }}">
            <a href="{{ $homeUrl }}" class="hover:text-primary hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">← Förstasidan</a>
        </p>

        {{-- The title large and centred, as the lead story on the front page. --}}
        <header class="mx-auto max-w-[1000px] text-center">
            <h1 class="font-display text-[clamp(40px,6.5vw,96px)] leading-[.9] font-normal tracking-[-.05em] text-balance wrap-anywhere">{{ $article['title'] }}</h1>
            <x-preview-edit-link :is-preview="$isPreview ?? false" :href="$editUrl ?? null" :title="$article['title']" class="mx-auto mt-4 flex" />

            <div class="mx-auto mt-8 flex max-w-[720px] flex-wrap items-center justify-center gap-x-6 gap-y-1 border-y border-ink py-2.5 text-ink/75 {{ $smallCaps }}">
                @if ($author)
                    <span class="min-w-0 wrap-anywhere">Av <span class="text-ink">{{ $author }}</span></span>
                @endif
                <span>
                    Skapad
                    <time datetime="{{ $article['created_at']->toIso8601String() }}">{{ $article['created_at']->locale('sv')->isoFormat('D MMM YYYY') }}</time>
                </span>
                @if ($hasContentModification)
                    <span>
                        Senast ändrad
                        <time datetime="{{ $contentModifiedAt->toIso8601String() }}">{{ $contentModifiedAt->locale('sv')->isoFormat('D MMM YYYY') }}</time>
                    </span>
                @endif
            </div>
            @if ($isAiProcessed)
                <x-ai-label class="mt-4" />
            @endif
        </header>

        @if ($hasImage && empty($article['image_in_body']))
            <figure class="mt-12">
                <img src="{{ $image['src'] }}"
                     alt="{{ $image['alt'] ?? '' }}"
                     @if (isset($image['width'])) width="{{ $image['width'] }}" @endif
                     @if (isset($image['height'])) height="{{ $image['height'] }}" @endif
                     class="h-auto w-full">
                @if (! empty($image['caption']) || ! empty($image['ai_generated']) || ! empty($image['credit_html']))
                    <figcaption class="mt-2 text-sm text-ink/75 italic">
                        {{ $image['caption'] ?? '' }}
                        @if (! empty($image['ai_generated']))
                            <small data-ai-image-label>AI-genererad bild</small>
                        @endif
                        {{-- Built from escaped values by App\Support\PhotoCredit. --}}
                        {!! $image['credit_html'] ?? '' !!}
                    </figcaption>
                @endif
            </figure>
        @endif

        {{-- One readable column. The article text is exactly as rendered for every template; its links, headings
             and lists share one style. --}}
        <div class="mx-auto max-w-[680px]">
            <div class="article-body mt-12 space-y-5 text-[18px] leading-[1.75]">{!! $article['body_html'] !!}</div>

            <x-source-box
                :sources="$article['sources']"
                :brand="$article['links']['brand'] ?? null"
                class="mt-12"
            />

            @isset($shareUrl)
                <x-share-links :url="$shareUrl" :title="$article['title']" class="mt-8" />
            @endisset
        </div>
    </article>

    @include('templates.partials.related-articles', ['class' => 'mx-auto mt-16 max-w-[1100px]'])
@endsection
