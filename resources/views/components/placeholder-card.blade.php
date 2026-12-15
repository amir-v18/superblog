@props(['stripes', 'stripeLabel', 'article' => null, 'superblog' => null, 'isPreview' => false])

{{-- Real articles fill this same card; empty slots keep the existing striped placeholder. The title link's ::after
     covers the whole card, so the card is clickable while the title stays the only link for keyboards and screen readers. --}}
<article @class(['group/card flex flex-col gap-1.75', 'relative' => $article && $superblog])>
    <div class="aspect-16/10 overflow-hidden rounded-[3px] border-[1.5px] border-dashed border-ink/30 {{ $article ? '' : $stripes }}">
        @if ($article?->image)
            <x-article-image :article="$article" :superblog="$superblog" :is-preview="$isPreview" class="size-full object-cover" />
        @elseif ($article)
            {{-- A real article without a picture gets a themed chart instead of the empty-slot stripes. --}}
            <x-infographic-placeholder :seed="$article->getKey()" />
        @else
            <span class="{{ $stripeLabel }}">Bild</span>
        @endif
    </div>
    @if ($article && $superblog)
        {{-- Exactly two lines tall (2 × 1.35em): a taller minimum height let the top of a clamped third line show under the "…". --}}
        <h3 class="my-1.75 line-clamp-2 min-h-[2.7em] font-display text-sm leading-[1.35] font-semibold">
            <a href="{{ \App\Support\ArticlePage::url($superblog, $article, $isPreview) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:underline">{{ $article->title }}</a>
        </h3>
        <x-article-date-lines :article="$article" class="text-[11px] text-ink/60" />
        <x-preview-edit-link :article="$article" :superblog="$superblog" :is-preview="$isPreview" />
    @else
        <div class="my-1.75 h-2.75 w-[92%] rounded-[3px] bg-ink/14"></div>
        <div class="my-1.75 h-2.75 w-[70%] rounded-[3px] bg-ink/14"></div>
        <span class="text-[11px] opacity-45">Tid · Författare</span>
    @endif
</article>
