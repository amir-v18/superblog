@extends('layouts.public')

@section('title', $article['meta_title'] ?? $article['title'])
{{-- Social cards (Facebook, LinkedIn, X) cut titles after about 70 characters, so they get a version shortened at a
     word with "…". The page title and the H1 keep the full title. --}}
@section('social_title', \Illuminate\Support\Str::limit($article['meta_title'] ?? $article['title'], 70, '…', preserveWords: true))
{{-- A null value here would open a long section that is never closed, so it must always be a string. --}}
@section('meta_description', $article['description'] ?? '')
@section('og_type', 'article')

@section('content')
    @php
        $image = $article['image'] ?? null;
        $hasImage = is_array($image) && ! empty($image['src']);
        $author = $article['author'] ?? null;
        $contentModifiedAt = $article['content_modified_at'] ?? null;
        $hasContentModification = $contentModifiedAt && $contentModifiedAt->greaterThan($article['created_at']);

        $blocks = [];
        if (! array_key_exists('body_html', $article)) {
            $blocks = $article['body'];
        }

        // RSS articles always go through AI transformation (RSS → AI → Article); there is no "ai" source type.
        $isAiProcessed = $article['is_ai_processed'] ?? $article['source_type'] === 'rss';
    @endphp

    @include('templates.partials.article-meta')

    {{-- Back to the front page, like the Klassisk article page; $homeUrl points at the preview while previewing. --}}
    <p class="mb-4 font-body text-sm">
        <a href="{{ $homeUrl ?? '#' }}" class="text-muted hover:text-primary hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">← Förstasidan</a>
    </p>

    <div class="rounded-lg bg-paper p-6 font-body text-ink sm:p-10">
        <article>
            <header>
                <h1 class="font-display text-4xl font-semibold tracking-tight">{{ $article['title'] }}</h1>
                <x-preview-edit-link :is-preview="$isPreview ?? false" :href="$editUrl ?? null" :title="$article['title']" class="mt-3" />

                <div class="mt-6 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted">

                    <div class="gap-x-2">
                        @if ($author)
                            <span>Av <span class="font-medium text-ink">{{ $author }}</span></span>
                        @endif
                        <span>Skapad:</span>
                        <time datetime="{{ $article['created_at']->toIso8601String() }}">
                            {{ $article['created_at']->locale('sv')->isoFormat('D MMM YYYY') }}
                        </time>
                    </div>

                    <div class="gap-x-2">
                        @if ($hasContentModification)
                            <span>Senast ändrad:</span>
                            <time datetime="{{ $contentModifiedAt->toIso8601String() }}">
                                {{ $contentModifiedAt->locale('sv')->isoFormat('D MMM YYYY') }}
                            </time>
                        @endif
                        @if ($isAiProcessed)
                            <x-ai-label />
                        @endif
                    </div>
                </div>
            </header>

            @if ($hasImage && empty($article['image_in_body']))
                <figure class="mt-8">
                    <img src="{{ $image['src'] }}"
                         alt="{{ $image['alt'] ?? '' }}"
                         @if (isset($image['width'])) width="{{ $image['width'] }}" @endif
                         @if (isset($image['height'])) height="{{ $image['height'] }}" @endif
                         class="h-auto w-full rounded-md">
                    @if (! empty($image['caption']) || ! empty($image['ai_generated']) || ! empty($image['credit_html']))
                        <figcaption class="mt-2 text-sm text-muted">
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

            <div class="relative mt-8">
                @if (array_key_exists('body_html', $article))
                    <div class="article-body space-y-4 leading-7">{!! $article['body_html'] !!}</div>
                @else
                    @foreach ($blocks as $block)
                        @switch($block['type'])
                            @case('h2')
                                <h2 class="mt-10 font-display text-2xl font-semibold">{{ $block['text'] }}</h2>
                                @break
                            @case('h3')
                                <h3 class="mt-8 font-display text-xl font-semibold">{{ $block['text'] }}</h3>
                                @break
                            @case('p')
                                <p class="mt-4 leading-7 first:mt-0">{{ $block['text'] }}</p>
                                @break
                        @endswitch
                    @endforeach
                @endif

            </div>

            <x-source-box
                :sources="$article['sources']"
                :brand="$article['links']['brand'] ?? null"
                class="mt-8"
            />

            @isset($shareUrl)
                <x-share-links :url="$shareUrl" :title="$article['title']" class="mt-8" />
            @endisset
        </article>

        @include('templates.partials.related-articles', ['class' => 'mt-14'])
    </div>
@endsection
