@extends('templates.classic.layout')

@section('title', $article['meta_title'] ?? $article['title'])
{{-- Social cards cut titles after about 70 characters, as on the Modern article page. --}}
@section('social_title', \Illuminate\Support\Str::limit($article['meta_title'] ?? $article['title'], 70, '…', preserveWords: true))
{{-- A null value here would open a long section that is never closed, so it must always be a string. --}}
@section('meta_description', $article['description'] ?? '')
@section('og_type', 'article')

@section('content')
    @include('templates.partials.article-meta')

    @php
        $image = $article['image'] ?? null;
        $hasImage = is_array($image) && ! empty($image['src']);
        $author = $article['author'] ?? null;
        $contentModifiedAt = $article['content_modified_at'] ?? null;
        $hasContentModification = $contentModifiedAt && $contentModifiedAt->greaterThan($article['created_at']);
        $byline = 'font-caps text-[11px] tracking-[.12em] text-muted uppercase';
        // RSS articles always go through AI transformation (RSS → AI → Article); there is no "ai" source type.
        $isAiProcessed = $article['is_ai_processed'] ?? $article['source_type'] === 'rss';
    @endphp

    {{-- One readable column in the middle of the sheet; newspaper columns would make long articles hard to read on screens. --}}
    <article class="mx-auto max-w-[720px] pt-7 @max-[640px]:pt-5">
        <header class="text-center">
            <h1 class="font-display text-[clamp(32px,5cqw,56px)] leading-[1.05] font-black tracking-[-.01em] text-balance wrap-anywhere @max-[640px]:text-[30px]">{{ $article['title'] }}</h1>
            <x-preview-edit-link :is-preview="$isPreview ?? false" :href="$editUrl ?? null" :title="$article['title']" class="mx-auto mt-3 flex" />

            <div class="mt-4 flex flex-wrap items-center justify-center gap-x-4 gap-y-1 border-y border-line py-[6px] {{ $byline }}">
                @if ($author)
                    <span>Av <span class="font-semibold text-ink">{{ $author }}</span></span>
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
                <x-ai-label class="mt-3" />
            @endif
        </header>

        @if ($hasImage && empty($article['image_in_body']))
            <figure class="mt-6">
                <div class="classic-plate">
                    <img src="{{ $image['src'] }}"
                         alt="{{ $image['alt'] ?? '' }}"
                         @if (isset($image['width'])) width="{{ $image['width'] }}" @endif
                         @if (isset($image['height'])) height="{{ $image['height'] }}" @endif
                         class="h-auto w-full">
                </div>
                @if (! empty($image['caption']) || ! empty($image['ai_generated']) || ! empty($image['credit_html']))
                    <figcaption class="mt-2 text-sm text-muted italic">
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

        <div class="article-body classic-article-body mt-7 space-y-4 text-[17px] leading-[1.7]">{!! $article['body_html'] !!}</div>

        <x-source-box
            :sources="$article['sources']"
            :brand="$article['links']['brand'] ?? null"
            class="mt-8"
        />

        @isset($shareUrl)
            <x-share-links :url="$shareUrl" :title="$article['title']" class="mt-8" />
        @endisset
    </article>

    @include('templates.partials.related-articles', ['class' => 'mx-auto mt-14 max-w-[720px]'])
@endsection
