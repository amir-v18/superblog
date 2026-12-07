@props(['article', 'superblog', 'isPreview' => false, 'class' => ''])

@if ($article?->image)
    <img
        src="{{ $isPreview ? route('admin.superblogs.articles.image', [$superblog, $article]) : \App\Support\PublicSite::imageUrl($superblog, $article->published_slug ?: $article->slug) }}"
        alt="{{ $article->image->alt_text ?? '' }}"
        class="{{ $class }}"
        loading="lazy"
        decoding="async"
    >
@endif
