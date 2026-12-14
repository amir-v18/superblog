@use('App\Support\Theme')
@inject('articlePage', 'App\Support\ArticlePage')
@php
    // $theme: a theme name or an array of overrides with a base 'name', as in layouts.public.
    $themeName = Theme::name($theme);
    $themeStyle = Theme::cssVariables($theme);
    $sidePadding = 'px-8 max-[760px]:px-4';
    $width = 'mx-auto w-full max-w-[1280px]';
    $eyebrow = 'text-[11px] font-bold tracking-[.16em] uppercase';
    // Articles arrive newest first: the lead story, four tiles beside it and up to four more tiles below.
    // Later pages (?sida=2 and on) show all their articles as tiles.
    $isFirstPage = $articlePages->onFirstPage();
    $lead = $isFirstPage ? $articles->first() : null;
    $tiles = $isFirstPage ? $articles->slice(1, 4)->values() : collect();
    $more = $isFirstPage ? $articles->slice(5)->values() : collect();
    // Empty slots (striped tiles, grey lines, hints for staff) are only drawn in the admin preview, so staff can see
    // the full layout. The live site shows only what exists.
    $showStandIns = $isPreview;
    $showTop = $lead !== null || $showStandIns;
    $tileSlots = $showStandIns ? 4 : $tiles->count();
    $moreSlots = $showStandIns ? 4 : $more->count();
    // With tiles beside it the lead story covers two columns and two rows; alone, it takes the whole width.
    $leadSize = $tileSlots > 0
        ? 'col-span-2 row-span-2 max-[1000px]:row-span-1 max-[640px]:col-span-1'
        : 'col-span-full';
    $leadIntroduction = $lead ? $articlePage->introduction($lead) : '';
    $darkStripes = 'grid place-items-center bg-paper/10 [background-image:repeating-linear-gradient(45deg,transparent_0_9px,color-mix(in_srgb,var(--paper)_8%,transparent)_9px_18px)]';
    $tileGrid = 'grid grid-cols-4 gap-5 max-[1000px]:grid-cols-2 max-[640px]:grid-cols-1';
@endphp
<!DOCTYPE html>
{{-- Front page of a magazine laid out as tiles of equal size, with the lead story covering four of them. --}}
<html lang="sv" @if ($themeName) data-theme="{{ $themeName }}" @endif @if ($themeStyle) style="{{ $themeStyle }}" @endif>
<head>
    @include('templates.partials.head')
</head>
<body @if ($isPreview) data-admin-preview-superblog-id="{{ $superblog->getKey() }}" @endif class="flex min-h-screen flex-col bg-paper font-body leading-[1.45] text-ink antialiased">
    {{-- Left out, since there is no data for them: sections, search, a menu and reader accounts. --}}
    <header>
        {{-- The magazine name is the page's single H1. A single word wider than the screen is broken, here and in the
             footer, so the page never scrolls sideways. --}}
        <div class="{{ $width }} flex flex-wrap items-end justify-between gap-x-8 gap-y-2 pt-8 pb-5 {{ $sidePadding }} max-[760px]:pt-6 max-[760px]:pb-4">
            <h1 class="min-w-0 font-logo text-[56px] leading-[.95] font-bold tracking-[-.04em] wrap-anywhere max-[760px]:text-[38px]"><span data-live-name>{{ $superblog->name }}</span></h1>
            @include('templates.partials.page-nav', ['class' => 'pb-1 ml-auto '.$eyebrow])
            <time datetime="{{ now()->toDateString() }}" class="pb-1 {{ $eyebrow }} text-ink/75">{{ now()->locale('sv')->isoFormat('dddd D MMMM YYYY') }}</time>
        </div>
        @if ($isFirstPage)
            <x-news-ticker :articles="$tickerArticles ?? collect()" :superblog="$superblog" :is-preview="$isPreview" variant="band" class="{{ $sidePadding }}" />
        @endif
    </header>

    <main class="flex-1 pb-14">
        @if ($isFirstPage)
            @if ($showTop)
                <section aria-label="Förstasidan" class="{{ $width }} pt-8 {{ $sidePadding }}">
                    <div class="{{ $tileGrid }}">
                        {{-- The title link's ::after covers the whole story, so all of it is clickable. --}}
                        <article class="group/card relative flex flex-col overflow-hidden bg-deep text-paper {{ $leadSize }}">
                            <div class="{{ $tileSlots > 0 ? 'aspect-16/9' : 'aspect-[21/9] max-[640px]:aspect-16/9' }} overflow-hidden {{ $lead ? '' : $darkStripes }}">
                                @if ($lead?->image)
                                    <x-article-image :article="$lead" :superblog="$superblog" :is-preview="$isPreview" class="size-full object-cover" />
                                @elseif ($lead)
                                    <x-infographic-placeholder :seed="$lead->getKey()" />
                                @else
                                    <span class="text-[11px] font-semibold tracking-[.12em] text-paper/80 uppercase">Huvudbild</span>
                                @endif
                            </div>
                            <div class="flex flex-1 flex-col gap-3 p-6 max-[640px]:p-5">
                                @if ($lead)
                                    <h2 class="font-display text-[34px] leading-[1.08] font-bold tracking-[-.02em] max-[640px]:text-[26px]">
                                        <a href="{{ \App\Support\ArticlePage::url($superblog, $lead, $isPreview) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:underline underline-offset-4">{{ $lead->title }}</a>
                                    </h2>
                                    @if ($leadIntroduction !== '')
                                        <p class="line-clamp-4 text-[17px] leading-normal text-paper/90">{{ $leadIntroduction }}</p>
                                    @endif
                                    <x-article-date-lines :article="$lead" class="mt-auto text-xs text-paper/85 wrap-anywhere" />
                                    <x-preview-edit-link :article="$lead" :superblog="$superblog" :is-preview="$isPreview" />
                                @else
                                    <div class="h-7 w-[85%] rounded-[3px] bg-paper/20"></div>
                                    <div class="h-7 w-[55%] rounded-[3px] bg-paper/20"></div>
                                    <span class="mt-auto text-[11px] text-paper/80">Här visas din första artikel</span>
                                @endif
                            </div>
                        </article>

                        @for ($slot = 0; $slot < $tileSlots; $slot++)
                            <x-rutor.card :article="$tiles->get($slot)" :superblog="$superblog" :is-preview="$isPreview" />
                        @endfor
                    </div>
                </section>
            @endif

            {{-- Between the top stories and the rest, on page 1 only. --}}
            <x-ad-slot :is-preview="$isPreview" class="{{ $width }} pt-10 {{ $sidePadding }}" />

            {{-- "Mest lästa" is always there; while it has no articles, the live site says so in one line. --}}
            <section aria-labelledby="most-read-heading" class="mt-10 bg-deep text-paper">
                <div class="{{ $width }} py-10 {{ $sidePadding }}">
                    <h2 id="most-read-heading" class="{{ $eyebrow }}">Mest lästa artiklar just nu</h2>
                    @if ($manualArticles->isNotEmpty())
                        <ol class="mt-6 grid grid-cols-5 gap-6 max-[1000px]:grid-cols-2 max-[640px]:grid-cols-1">
                            @foreach ($manualArticles as $article)
                                <li class="group/card relative flex flex-col gap-2 border-t border-paper/30 pt-4">
                                    <span aria-hidden="true" class="font-display text-[40px] leading-none font-bold text-paper/70">{{ $loop->iteration }}</span>
                                    <a href="{{ \App\Support\ArticlePage::url($superblog, $article, $isPreview) }}" class="font-display text-[17px] leading-snug font-semibold after:absolute after:inset-0 after:z-1 group-hover/card:underline underline-offset-4">{{ $article->title }}</a>
                                    <x-article-date-lines :article="$article" class="text-[11px] text-paper/85 wrap-anywhere" />
                                    <x-preview-edit-link :article="$article" :superblog="$superblog" :is-preview="$isPreview" />
                                </li>
                            @endforeach
                        </ol>
                    @elseif (! $showStandIns)
                        <p class="mt-4 text-sm text-paper/85">De mest lästa artiklarna visas här snart.</p>
                    @elseif ($articles->isEmpty())
                        <div class="mt-6 grid grid-cols-5 gap-6 max-[1000px]:grid-cols-2 max-[640px]:grid-cols-1">
                            @foreach (range(1, 5) as $rank)
                                <div class="flex flex-col gap-2 border-t border-paper/30 pt-4">
                                    <span aria-hidden="true" class="font-display text-[40px] leading-none font-bold text-paper/40">{{ $rank }}</span>
                                    <div class="h-3 w-[92%] rounded-[3px] bg-paper/20"></div>
                                    <div class="h-3 w-[70%] rounded-[3px] bg-paper/20"></div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="mt-4 text-sm text-paper/85">Manuella artiklar visas här när de publiceras.</p>
                    @endif
                </div>
            </section>

            @if ($moreSlots > 0)
                <section aria-labelledby="more-heading" class="{{ $width }} pt-12 {{ $sidePadding }}">
                    <h2 id="more-heading" class="mb-5 border-b-2 border-ink pb-2 font-display text-[26px] leading-tight font-bold tracking-[-.02em]">Fler artiklar</h2>
                    <div class="{{ $tileGrid }}">
                        @for ($slot = 0; $slot < $moreSlots; $slot++)
                            <x-rutor.card :article="$more->get($slot)" :superblog="$superblog" :is-preview="$isPreview" />
                        @endfor
                    </div>
                </section>
            @endif
        @else
            {{-- Later pages: the older articles as tiles, newest first. The magazine name stays the page's H1. --}}
            <section aria-labelledby="older-heading" class="{{ $width }} pt-8 {{ $sidePadding }}">
                <p class="{{ $eyebrow }} text-primary">Sida {{ $articlePages->currentPage() }}</p>
                <h2 id="older-heading" class="mt-1.5 mb-5 border-b-2 border-ink pb-2 font-display text-[26px] leading-tight font-bold tracking-[-.02em]">Äldre artiklar</h2>
                <div class="{{ $tileGrid }}">
                    @foreach ($articles as $article)
                        <x-rutor.card :article="$article" :superblog="$superblog" :is-preview="$isPreview" />
                    @endforeach
                </div>
            </section>
        @endif

        @if ($articlePages->hasPages())
            <div class="{{ $width }} pt-10 {{ $sidePadding }}">
                @include('templates.partials.pagination', ['paginator' => $articlePages])
            </div>
        @endif
    </main>

    <footer class="bg-ink text-paper">
        <div class="{{ $width }} grid gap-2 pt-8 pb-10 {{ $sidePadding }}">
            <p class="font-logo text-[32px] leading-none font-bold tracking-[-.04em] wrap-anywhere"><span data-live-name>{{ $superblog->name }}</span></p>
            <small class="text-[13px] text-paper/85 wrap-anywhere">&copy; {{ now()->year }} <span data-live-name>{{ $superblog->name }}</span>. Alla rättigheter förbehållna.</small>
            @include('templates.partials.publisher', ['magazineName' => $superblog->name, 'class' => 'text-[13px] text-paper/85'])
        </div>
    </footer>
</body>
</html>
