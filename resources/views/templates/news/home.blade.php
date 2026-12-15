@use('App\Support\Theme')
@php
    // $theme: a theme name or an array of overrides with a base 'name', as in layouts.public.
    $themeName = Theme::name($theme);
    $themeStyle = Theme::cssVariables($theme);
    $sidePadding = 'px-10 max-[760px]:px-[18px]';
    // Striped picture area for the lead story and the cards (passed to x-placeholder-card). Real articles take the slots
    // in date order; in the preview, slots without an article keep the stripes and grey lines, so no titles or texts
    // are ever made up.
    $stripes = 'grid place-items-center bg-ink/10 [background-image:repeating-linear-gradient(45deg,transparent_0_9px,color-mix(in_srgb,var(--ink)_6%,transparent)_9px_18px)]';
    $stripeLabel = 'text-[11px] font-semibold tracking-[.12em] text-ink/50 uppercase';
    $eyebrow = 'text-[10px] font-bold tracking-[.16em] text-primary uppercase';
    $featuredArticle = $articles->first();
    $middleArticles = $articles->slice(1, 2)->values();
    $latestArticles = $articles->slice(3, 6)->values();
    // Empty slots (striped cards, grey lines, hints for staff) are only drawn in the admin preview, so staff can see
    // the full layout. The live site shows only what exists, and the top row drops the columns that would be empty.
    $showStandIns = $isPreview;
    $latestPlaceholderCount = $showStandIns ? max(0, 6 - $latestArticles->count()) : 0;
    $showFeatured = $featuredArticle !== null || $showStandIns;
    $showMiddle = $middleArticles->isNotEmpty() || $showStandIns;
    // "Mest lästa" is always there; while it has no articles, the live site says so in one line.
    $showSidebar = true;
    $emptyMostRead = 'De mest lästa artiklarna visas här snart.';
    $topColumns = match (true) {
        $showFeatured && $showMiddle && $showSidebar => 'grid-cols-[2fr_1fr_.9fr]',
        $showFeatured && $showMiddle => 'grid-cols-[2fr_1fr]',
        $showFeatured && $showSidebar => 'grid-cols-[2fr_.9fr]',
        default => 'grid-cols-1',
    };
@endphp
<!DOCTYPE html>
{{-- Front page of the magazine. Its own document, because layouts.public has a generic header that does not belong here. --}}
<html lang="sv" @if ($themeName) data-theme="{{ $themeName }}" @endif @if ($themeStyle) style="{{ $themeStyle }}" @endif>
<head>
    @include('templates.partials.head')
</head>
<body @if ($isPreview) data-admin-preview-superblog-id="{{ $superblog->getKey() }}" @endif class="flex min-h-screen flex-col bg-paper font-body leading-[1.4] text-ink antialiased">
    {{-- Left out for now: section menu, tagline and newsletter. "Logga in"/"Prenumerera" are only for the look (x-site-account-links). Ads have one slot (x-ad-slot). --}}
    <header>
        {{-- The date on the left (left out below 760 px) and "Logga in"/"Prenumerera" on the right. --}}
        <div class="flex items-center justify-between gap-4 border-b border-ink/14 py-1.5 text-[11px] tracking-[.1em] uppercase max-[760px]:justify-end {{ $sidePadding }}">
            <time datetime="{{ now()->toDateString() }}" class="max-[760px]:hidden">{{ now()->locale('sv')->isoFormat('dddd D MMMM YYYY') }}</time>
            @include('templates.partials.page-nav', ['class' => 'max-[760px]:mr-auto'])
            <x-site-account-links />
        </div>
        {{-- The magazine name is the page's single H1 until articles exist. The dot is decoration, so screen readers skip it.
             A single word wider than the screen is broken, here and in the footer, so the page never scrolls sideways. --}}
        <h1 class="pt-[26px] pb-[22px] text-center font-display text-[64px] leading-none font-semibold tracking-[-.045em] wrap-anywhere max-[760px]:pt-[18px] max-[760px]:pb-[14px] max-[760px]:text-[42px]"><span data-live-name>{{ $superblog->name }}</span><span aria-hidden="true" class="text-primary italic">.</span></h1>
        @if ($articlePages->onFirstPage())
            <x-news-ticker :articles="$tickerArticles ?? collect()" :superblog="$superblog" :is-preview="$isPreview" class="{{ $sidePadding }}" />
        @endif
    </header>

    {{-- Section labels above the cards are left out, since there are no sections yet. --}}
    <main class="flex-1 pb-6">
        @if ($articlePages->onFirstPage())
        @if ($showFeatured || $showSidebar)
        <section aria-label="Förstasidan" class="pt-[26px] pb-2.5 {{ $sidePadding }}">
            <div class="grid {{ $topColumns }} gap-6 max-[760px]:grid-cols-1">
                @if ($showFeatured)
                {{-- isolate + -z-10 put the image behind the text box without positioning the box, so the title link's
                     ::after covers the whole card and not only the box. --}}
                <article class="group/card relative isolate flex min-h-[470px] items-end overflow-hidden rounded-md border-[1.5px] border-dashed border-ink/30 p-5 max-[760px]:min-h-[340px]">
                    <div class="absolute inset-0 -z-10 {{ $featuredArticle ? '' : $stripes }}">
                        @if ($featuredArticle?->image)
                            <x-article-image :article="$featuredArticle" :superblog="$superblog" :is-preview="$isPreview" class="size-full object-cover" />
                        @elseif ($featuredArticle)
                            <x-infographic-placeholder :seed="$featuredArticle->getKey()" />
                        @else
                            <span class="{{ $stripeLabel }}">Huvudbild</span>
                        @endif
                    </div>
                    @if ($featuredArticle)
                        <div class="flex w-full flex-col gap-2 rounded-md bg-paper/92 p-4">
                            <p class="{{ $eyebrow }}">Senaste artikeln</p>
                            <h2 class="line-clamp-3 font-display text-3xl leading-tight font-semibold tracking-tight">
                                <a href="{{ \App\Support\ArticlePage::url($superblog, $featuredArticle, $isPreview) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:underline">{{ $featuredArticle->title }}</a>
                            </h2>
                            <x-article-date-lines :article="$featuredArticle" class="text-xs text-ink/60" />
                            <x-preview-edit-link :article="$featuredArticle" :superblog="$superblog" :is-preview="$isPreview" />
                        </div>
                    @else
                        <div class="flex w-full flex-col gap-2 rounded-md bg-paper/92 p-4">
                            <div class="my-2.5 h-[26px] rounded-[3px] bg-ink/14"></div>
                            <div class="my-2.5 h-[26px] w-[60%] rounded-[3px] bg-ink/14"></div>
                            <span class="text-[11px] opacity-72">Här visas din första artikel</span>
                        </div>
                    @endif
                </article>
                @endif

                @if ($showMiddle)
                <div class="flex flex-col gap-5">
                    @foreach (range(0, 1) as $slot)
                        @continue(! $showStandIns && $middleArticles->get($slot) === null)
                        <x-placeholder-card :stripes="$stripes" :stripe-label="$stripeLabel" :article="$middleArticles->get($slot)" :superblog="$superblog" :is-preview="$isPreview" />
                    @endforeach
                </div>
                @endif

                @if ($showSidebar)
                <aside aria-labelledby="latest-sidebar-heading" class="border-l border-ink/15 pl-5 max-[760px]:border-l-0 max-[760px]:pl-0">
                    <h2 id="latest-sidebar-heading" class="mb-1 border-b-3 border-primary pb-2 {{ $eyebrow }}">Mest lästa artiklar just nu</h2>
                    @forelse ($manualArticles as $article)
                        <div class="group/card relative border-b border-ink/12 py-3">
                            <a href="{{ \App\Support\ArticlePage::url($superblog, $article, $isPreview) }}" class="block font-medium after:absolute after:inset-0 after:z-1 group-hover/card:underline">{{ $article->title }}</a>
                            <x-article-date-lines :article="$article" class="mt-1 text-[11px] text-ink/60" />
                            <x-preview-edit-link :article="$article" :superblog="$superblog" :is-preview="$isPreview" class="mt-1.5" />
                        </div>
                    @empty
                        @if (! $showStandIns)
                            <p class="py-3 text-sm text-ink/60">{{ $emptyMostRead }}</p>
                        @elseif ($articles->isEmpty())
                            @foreach (range(1, 5) as $rank)
                                <div class="grid grid-cols-[22px_1fr] items-center gap-2 border-b border-ink/12 py-[11px]">
                                    <span class="font-display text-[22px] leading-none font-medium text-primary opacity-40">{{ $rank }}</span>
                                    <div>
                                        <div class="my-[3px] h-[11px] w-[92%] rounded-[3px] bg-ink/14"></div>
                                        <div class="my-[3px] h-[11px] w-[70%] rounded-[3px] bg-ink/14"></div>
                                    </div>
                                </div>
                            @endforeach
                        @else
                            <p class="py-3 text-sm text-ink/60">Manuella artiklar visas här när de publiceras.</p>
                        @endif
                    @endforelse
                </aside>
                @endif
            </div>
        </section>
        @endif

        {{-- Between the top stories and the grid, on page 1 only. --}}
        <x-ad-slot :is-preview="$isPreview" class="pt-[26px] {{ $sidePadding }}" />

        @if ($latestArticles->isNotEmpty() || $showStandIns)
        <section aria-labelledby="latest-heading" class="pt-[26px] pb-2.5 {{ $sidePadding }}">
            <p class="{{ $eyebrow }}">Det senaste</p>
            <h2 id="latest-heading" class="mt-1.5 mb-[18px] font-display text-[30px] leading-[1.1] font-semibold tracking-[-.02em]">Nytt från redaktionen</h2>
            <div class="grid grid-cols-3 gap-x-6 gap-y-[26px] max-[760px]:grid-cols-1">
                @foreach ($latestArticles as $article)
                    <x-placeholder-card :stripes="$stripes" :stripe-label="$stripeLabel" :article="$article" :superblog="$superblog" :is-preview="$isPreview" />
                @endforeach
                @for ($slot = 0; $slot < $latestPlaceholderCount; $slot++)
                    <x-placeholder-card :stripes="$stripes" :stripe-label="$stripeLabel" />
                @endfor
            </div>
        </section>
        @endif
        @else
            {{-- Later pages: the older articles as a plain grid, newest first. The magazine name stays the page's H1. --}}
            <section aria-labelledby="older-heading" class="pt-[26px] pb-2.5 {{ $sidePadding }}">
                <p class="{{ $eyebrow }}">Sida {{ $articlePages->currentPage() }}</p>
                <h2 id="older-heading" class="mt-1.5 mb-[18px] font-display text-[30px] leading-[1.1] font-semibold tracking-[-.02em]">Äldre artiklar</h2>
                <div class="grid grid-cols-3 gap-x-6 gap-y-[26px] max-[760px]:grid-cols-1">
                    @foreach ($articles as $article)
                        <x-placeholder-card :stripes="$stripes" :stripe-label="$stripeLabel" :article="$article" :superblog="$superblog" :is-preview="$isPreview" />
                    @endforeach
                </div>
            </section>
        @endif

        @if ($articlePages->hasPages())
            <div class="pt-6 {{ $sidePadding }}">
                @include('templates.partials.pagination', ['paginator' => $articlePages])
            </div>
        @endif
    </main>

    <footer class="grid gap-2 border-t border-ink/15 pt-7 pb-[34px] text-[13px] {{ $sidePadding }}">
        <p class="pb-2.5 font-display text-[34px] leading-none font-semibold tracking-[-.045em] wrap-anywhere"><span data-live-name>{{ $superblog->name }}</span><span aria-hidden="true" class="text-primary italic">.</span></p>
        <small class="text-ink/60 wrap-anywhere">&copy; {{ now()->year }} <span data-live-name>{{ $superblog->name }}</span>. Alla rättigheter förbehållna.</small>
        @include('templates.partials.publisher', ['magazineName' => $superblog->name, 'class' => 'text-ink/60'])
    </footer>
</body>
</html>
