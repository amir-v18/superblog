@props(['article', 'superblog', 'isPreview' => false, 'class' => ''])

@if ($article?->image)
    @php($routeArticle = $isPreview ? $article : ($article->published_slug ?: $article->slug))
    <img
        src="{{ route($isPreview ? 'admin.superblogs.articles.image' : 'public.superblogs.articles.image', [$superblog, $routeArticle]) }}"
        alt="{{ $article->image->alt_text ?? '' }}"
        class="{{ $class }}"
        loading="lazy"
        decoding="async"
    >
@endif
