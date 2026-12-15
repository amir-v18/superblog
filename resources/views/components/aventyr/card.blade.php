@props(['article' => null, 'superblog' => null, 'isPreview' => false, 'number' => null])
@inject('articlePage', 'App\Support\ArticlePage')

@php
    // A slot without an article keeps a striped picture area and grey lines, so no title or text is ever made up.
    // Only the admin preview passes such slots; the live page leaves them out.
    $stripes = 'grid place-items-center bg-ink/10 [background-image:repeating-linear-gradient(45deg,transparent_0_9px,color-mix(in_srgb,var(--ink)_6%,transparent)_9px_18px)]';
    $introduction = $article ? $articlePage->introduction($article) : '';
@endphp

{{-- A tall story card. The title link's ::after covers the whole card, so the card is clickable while the title
     stays the only link for keyboards and screen readers. --}}
<article {{ $attributes->class('group/card relative flex flex-col') }}>
    <div class="aspect-[4/5] overflow-hidden {{ $article ? '' : $stripes }}">
        @if ($article?->image)
            <x-article-image :article="$article" :superblog="$superblog" :is-preview="$isPreview" class="size-full object-cover transition duration-700 group-hover/card:scale-105 motion-reduce:transition-none motion-reduce:group-hover/card:scale-100" />
        @elseif ($article)
            <x-infographic-placeholder :seed="$article->getKey()" />
        @else
            <span class="text-[11px] font-semibold tracking-[.12em] text-ink/60 uppercase">Bild</span>
        @endif
    </div>
    @if ($number)
        <p aria-hidden="true" class="mt-5 text-[11px] font-bold tracking-[.18em] text-primary">{{ $number }}</p>
    @endif
    @if ($article && $superblog)
        <h3 class="mt-3 font-display text-[30px] leading-[1.05] font-semibold tracking-[-.03em] max-[760px]:text-[26px]">
            <a href="{{ \App\Support\ArticlePage::url($superblog, $article, $isPreview) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:underline underline-offset-4">{{ $article->title }}</a>
        </h3>
        @if ($introduction !== '')
            <p class="mt-3 line-clamp-3 max-w-sm text-sm leading-relaxed text-ink/75">{{ $introduction }}</p>
        @endif
        <x-article-date-lines :article="$article" class="mt-4 text-[11px] text-ink/75 wrap-anywhere" />
        <x-preview-edit-link :article="$article" :superblog="$superblog" :is-preview="$isPreview" class="mt-2" />
    @else
        <div class="mt-3 h-6 w-[90%] rounded-[3px] bg-ink/14"></div>
        <div class="mt-2 h-6 w-[60%] rounded-[3px] bg-ink/14"></div>
        <span class="mt-4 text-[11px] text-ink/60">Tid · Författare</span>
    @endif
</article>
