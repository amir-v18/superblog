@props(['articles', 'superblog', 'isPreview' => false, 'variant' => 'modern'])

@php
    // "Aktuellt just nu": manual articles, titles only. The same ones as "Mest lästa" while they all fit there, otherwise
    // the ones that did not fit (SuperblogHomeContent).
    // The live site leaves the strip out while it is empty; the admin preview shows where it will sit.
    $isClassic = $variant === 'classic';
    $hasArticles = $articles->isNotEmpty();
    // About six seconds per title keeps the speed the same however many titles there are.
    $duration = max(20, $articles->count() * 6);
    $label = $isClassic
        ? 'font-caps text-[11px] tracking-[.16em] uppercase'
        : 'rounded-[3px] bg-primary px-2 py-1 text-[10px] font-bold tracking-[.16em] text-paper uppercase';
    $title = $isClassic ? 'font-display text-[15px] italic' : 'text-[13px] font-medium';
@endphp

@if ($hasArticles || $isPreview)
    {{-- Moving text has to be stoppable (WCAG 2.2.2): it pauses while hovered or focused, and with
         reduced motion it does not move at all but can be scrolled sideways. The second copy of the list only makes the
         loop seamless, so screen readers and the keyboard skip it. --}}
    <section aria-labelledby="ticker-heading" data-ticker style="--ticker-duration: {{ $duration }}s"
             {{ $attributes->class(['news-ticker flex h-9 items-center gap-3 overflow-hidden', $isClassic ? 'border-b border-line' : 'border-y border-ink/14 bg-ink/[.03]']) }}>
        <h2 id="ticker-heading" class="flex shrink-0 items-center gap-1.5 {{ $label }}">
            <span aria-hidden="true" class="relative flex size-1.5">
                <span class="absolute inline-flex size-full animate-ping rounded-full opacity-60 motion-reduce:animate-none {{ $isClassic ? 'bg-primary' : 'bg-paper' }}"></span>
                <span class="relative inline-flex size-1.5 rounded-full {{ $isClassic ? 'bg-primary' : 'bg-paper' }}"></span>
            </span>
            Aktuellt just nu
        </h2>

        @if ($hasArticles)
            <div class="news-ticker-viewport @container min-w-0 flex-1 overflow-hidden">
                <div class="news-ticker-track flex w-max">
                    @foreach ([false, true] as $isCopy)
                        {{-- Each title starts with its own diamond, and justify-around shares any free width equally
                             around the items: a few short titles spread evenly over the strip instead of leaving a gap at
                             the end. The half-space at both ends of a copy adds up to one full space where the two copies
                             meet, so the loop keeps the same rhythm. --}}
                        <ul @if ($isCopy) aria-hidden="true" class="news-ticker-copy flex min-w-[100cqw] shrink-0 items-center justify-around" @else class="flex min-w-[100cqw] shrink-0 items-center justify-around" @endif>
                            @foreach ($articles as $article)
                                <li class="flex shrink-0 items-center gap-2 px-4">
                                    <span aria-hidden="true" class="text-[9px] text-primary">◆</span>
                                    <a href="{{ \App\Support\ArticlePage::url($superblog, $article, $isPreview) }}" @if ($isCopy) tabindex="-1" @endif
                                       class="whitespace-nowrap {{ $title }} hover:text-primary hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">{{ $article->title }}</a>
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                </div>
            </div>
        @else
            {{-- Admin preview only: no title is ever made up, so the strip explains what will run here. --}}
            <p class="min-w-0 truncate text-[13px] text-ink/50">Publicerade manuella artiklar rullar här.</p>
        @endif
    </section>
@endif
