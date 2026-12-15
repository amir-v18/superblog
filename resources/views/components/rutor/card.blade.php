@props(['article' => null, 'superblog' => null, 'isPreview' => false])

@php
    // A slot without an article keeps a striped picture area and grey lines, so no title or text is ever made up.
    // Only the admin preview passes such slots; the live page leaves them out.
    $stripes = 'grid place-items-center bg-ink/10 [background-image:repeating-linear-gradient(45deg,transparent_0_9px,color-mix(in_srgb,var(--ink)_6%,transparent)_9px_18px)]';
@endphp

{{-- One tile of the front page. The title link's ::after covers the whole tile, so the tile is clickable while the
     title stays the only link for keyboards and screen readers. --}}
<article {{ $attributes->class('group/card relative flex flex-col overflow-hidden border border-line bg-white') }}>
    <div class="aspect-16/10 overflow-hidden {{ $article ? '' : $stripes }}">
        @if ($article?->image)
            <x-article-image :article="$article" :superblog="$superblog" :is-preview="$isPreview" class="size-full object-cover" />
        @elseif ($article)
            <x-infographic-placeholder :seed="$article->getKey()" />
        @else
            <span class="text-[11px] font-semibold tracking-[.12em] text-ink/60 uppercase">Bild</span>
        @endif
    </div>
    <div class="flex flex-1 flex-col gap-2 p-4">
        @if ($article && $superblog)
            <h3 class="font-display text-[17px] leading-snug font-semibold tracking-[-.01em]">
                <a href="{{ \App\Support\ArticlePage::url($superblog, $article, $isPreview) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:underline underline-offset-4">{{ $article->title }}</a>
            </h3>
            <x-article-date-lines :article="$article" class="mt-auto text-[11px] text-ink/75 wrap-anywhere" />
            <x-preview-edit-link :article="$article" :superblog="$superblog" :is-preview="$isPreview" />
        @else
            <div class="h-3 w-[92%] rounded-[3px] bg-ink/14"></div>
            <div class="h-3 w-[70%] rounded-[3px] bg-ink/14"></div>
            <span class="mt-auto text-[11px] text-ink/60">Tid · Författare</span>
        @endif
    </div>
</article>
