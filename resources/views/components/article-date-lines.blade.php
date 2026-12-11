@props(['article'])

{{-- Without its own byline an article is the magazine's; demo articles have no magazine. --}}
@php($author = $article->author_name ?: ($article->superblog?->editorialByline() ?? 'Redaktionen'))
@php($contentModifiedAt = $article->content_modified_at)
@php($hasContentModification = $contentModifiedAt && $contentModifiedAt->greaterThan($article->created_at))

<div {{ $attributes->class('grid gap-y-0.5') }}>
    <div><span>Av </span><span class="font-semibold">{{ $author }}</span></div>
    <div>
        <span>Skapad:</span>
        <time datetime="{{ $article->created_at->toIso8601String() }}">{{ $article->created_at->locale('sv')->isoFormat('D MMM YYYY') }}</time>
    </div>
    @if ($hasContentModification)
        <div>
            <span>Senast ändrad:</span>
            <time datetime="{{ $contentModifiedAt->toIso8601String() }}">{{ $contentModifiedAt->locale('sv')->isoFormat('D MMM YYYY') }}</time>
        </div>
    @endif
</div>
