{{-- Article SEO shared by every template's article view: JSON-LD, Open Graph image and dates, and the X card.
     Each view still sets its own title, social_title, meta_description and og_type sections. --}}
@php
    $image = $article['image'] ?? null;
    $hasImage = is_array($image) && ! empty($image['src']);
    $author = $article['author'] ?? null;
    $contentModifiedAt = $article['content_modified_at'] ?? null;
    $hasContentModification = $contentModifiedAt && $contentModifiedAt->greaterThan($article['created_at']);

    $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'NewsArticle',
        // Google reads at most 110 characters of an Article headline.
        'headline' => \Illuminate\Support\Str::limit($article['title'], 110, '…', preserveWords: true),
        // Public articles always have a first-publication date; only a never-published draft in the admin preview lacks one.
        ...($article['published_at'] ? ['datePublished' => $article['published_at']->toIso8601String()] : []),
        'isAccessibleForFree' => true,
    ];

    if ($hasContentModification) {
        $jsonLd['dateModified'] = $contentModifiedAt->toIso8601String();
    }

    if (! empty($article['description'])) {
        $jsonLd['description'] = $article['description'];
    }

    if ($hasImage && isset($image['width'], $image['height'])) {
        $jsonLd['image'] = [[
            '@type' => 'ImageObject',
            'url' => $image['src'],
            'width' => $image['width'],
            'height' => $image['height'],
        ]];
    }

    if ($author) {
        $jsonLd['author'] = [['@type' => 'Person', 'name' => $author]];
    }

    // The RSS sources the article was rewritten from (Källor), as the works it is based on. The brand link is a
    // customer link, not a source, so it is left out.
    $sources = $article['sources'] ?? [];
    if ($sources !== []) {
        $jsonLd['isBasedOn'] = array_map(fn (array $source): array => array_filter([
            '@type' => 'NewsArticle',
            'headline' => \Illuminate\Support\Str::limit($source['name'], 110, '…', preserveWords: true),
            'url' => $source['url'],
            'publisher' => ['@type' => 'Organization', 'name' => $source['publisher']],
            'datePublished' => ($source['published_at'] ?? null)?->toIso8601String(),
        ]), $sources);
    }
@endphp

@push('head')
    @if ($hasImage)
        <meta property="og:image" content="{{ $image['src'] }}">
        @if (isset($image['width'], $image['height']))
            <meta property="og:image:width" content="{{ $image['width'] }}">
            <meta property="og:image:height" content="{{ $image['height'] }}">
        @endif
        @if (! empty($image['alt']))
            <meta property="og:image:alt" content="{{ $image['alt'] }}">
        @endif
    @endif
    @if ($article['published_at'])
        <meta property="article:published_time" content="{{ $article['published_at']->toIso8601String() }}">
    @endif
    @if ($hasContentModification)
        <meta property="article:modified_time" content="{{ $contentModifiedAt->toIso8601String() }}">
    @endif
    <meta name="twitter:card" content="{{ $hasImage ? 'summary_large_image' : 'summary' }}">
    {{-- Raw output is required for valid JSON. JSON_HEX_TAG encodes < and > as </>, so no value can close the script tag. --}}
    <script type="application/ld+json">{!! json_encode($jsonLd, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
