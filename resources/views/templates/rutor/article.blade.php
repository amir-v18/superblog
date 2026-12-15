@extends('templates.rutor.layout')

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
    @endphp

    <p class="mx-auto mb-5 max-w-[820px] text-sm">
        <a href="{{ $homeUrl }}" class="font-semibold hover:text-primary hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">← Förstasidan</a>
    </p>

    {{-- One readable column, set in a light tile like the cards on the front page. --}}
    <article class="mx-auto max-w-[820px] border border-line bg-white p-10 max-[760px]:p-5">
        <header>
            <h1 class="font-display text-[44px] leading-[1.08] font-bold tracking-[-.02em] text-balance wrap-anywhere max-[760px]:text-[30px]">{{ $article['title'] }}</h1>
            <x-preview-edit-link :is-preview="$isPreview ?? false" :href="$editUrl ?? null" :title="$article['title']" class="mt-3" />

            <div class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-1 border-t-2 border-ink pt-3 text-[13px] text-ink/75">
                @if ($author)
                    <span class="min-w-0 wrap-anywhere">Av <span class="font-semibold text-ink">{{ $author }}</span></span>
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
            <figure class="mt-8">
                <img src="{{ $image['src'] }}"
                     alt="{{ $image['alt'] ?? '' }}"
                     @if (isset($image['width'])) width="{{ $image['width'] }}" @endif
                     @if (isset($image['height'])) height="{{ $image['height'] }}" @endif
                     class="h-auto w-full">
                @if (! empty($image['caption']) || ! empty($image['ai_generated']) || ! empty($image['credit_html']))
                    <figcaption class="mt-2 text-sm text-ink/75">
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

        {{-- The article text exactly as rendered for every template; its links, headings and lists share one style. --}}
        <div class="article-body mt-8 space-y-4 text-[18px] leading-[1.7]">{!! $article['body_html'] !!}</div>

        <x-source-box
            :sources="$article['sources']"
            :brand="$article['links']['brand'] ?? null"
            class="mt-10"
        />

        @isset($shareUrl)
            <x-share-links :url="$shareUrl" :title="$article['title']" class="mt-8" />
        @endisset
    </article>

    @include('templates.partials.related-articles', ['class' => 'mx-auto mt-12 max-w-[820px]'])
@endsection
